import os
from threading import Lock

import numpy as np
from fastapi import FastAPI, File, Form, HTTPException, UploadFile
from PIL import Image

from moderation import Moderator
from prepare_moderation import MODEL as MODERATION_MODEL
from labels import (
    ANIMAL_GATE, CATEGORY_LABELS, ENABLE_MULTI_VIEW, EVENT_PROMPTS, INDEX, LIVING_GATE_LABELS,
    MACRO_GROUPS, MACRO_PARENT, MACRO_CHOICES,
    MAX_SPECIES_PER_GROUP, MAX_TAGS, MIN_SCORE, MIN_SPECIES_SCORE,
    REFINEMENT_GATE, REFINEMENT_GROUPS,
    SPECIES_RELATIVE_GATE, SCENE_TOPICS, SEARCH_GROUPS, PHOTO_LABELS, DETAIL_ONLY, normalize_tag,
)

if os.getenv("VISION_ARTIFACT_DIR"):
    import onnx_backend as backend
else:
    import torch_backend as backend

app = FastAPI(title="photo-journal-vision-tagger")
MODEL = backend.model_name
moderator = Moderator()
inference_lock = Lock()


def get_multiview_images(pil: Image.Image) -> list[Image.Image]:
    if not ENABLE_MULTI_VIEW:
        return [pil]

    width, height = pil.size
    views = [pil]
    if width < 320 or height < 320:
        return views

    crop_w = int(width * 0.70)
    crop_h = int(height * 0.70)
    left = max(0, (width - crop_w) // 2)
    top = max(0, (height - crop_h) // 2)
    views.append(pil.crop((left, top, left + crop_w, top + crop_h)))

    return views


def image_logits(pil):
    return backend.logits(get_multiview_images(pil))


def probabilities(logits, labels, multi_view=True):
    views = logits if multi_view else logits[:1]
    values = views[:, [INDEX[label] for label in labels]]
    if backend.siglip:
        probs = 1 / (1 + np.exp(-np.clip(values, -80, 80)))
    else:
        exp = np.exp(values - values.max(axis=1, keepdims=True))
        probs = exp / exp.sum(axis=1, keepdims=True)
    return probs


def classify_labels(logits, labels, threshold, multi_view=True):
    scores = probabilities(logits, labels, multi_view).max(axis=0)
    best = {}
    for label, score in zip(labels, scores.tolist()):
        if score >= threshold:
            name = normalize_tag(label)
            best[name] = max(score, best.get(name, 0.0))
    return best


def filter_competitive(candidates, base_threshold: float):
    if not candidates:
        return []

    best_score = max(score for _, score in candidates)
    dynamic_threshold = max(base_threshold, best_score * SPECIES_RELATIVE_GATE)

    return [(label, score) for label, score in candidates if score >= dynamic_threshold]


def top_labels(candidates, limit: int):
    ordered = sorted(candidates, key=lambda item: item[1], reverse=True)
    if limit <= 0:
        return ordered
    return ordered[:limit]


def macro_subject(logits, broad):
    parent = max(MACRO_GROUPS, key=lambda group: broad.get(group, 0))
    if broad.get(parent, 0) < ANIMAL_GATE and sum(broad.get(g, 0) for g in MACRO_GROUPS) < 0.50:
        return {}
    result = {parent: broad[parent]} if broad[parent] >= ANIMAL_GATE else {}

    # A crop can confirm a species, but should not replace the full-frame subject.
    scores = probabilities(logits, MACRO_CHOICES)
    winner = scores[0].argmax()
    label = MACRO_CHOICES[winner]
    family = MACRO_PARENT.get(label)
    if not family or scores[0, winner] < 0.10:
        return result
    choices = [*REFINEMENT_GROUPS[family], f"other {family}"]
    score = float(probabilities(logits, choices, False)[0, choices.index(label)])
    if len(scores) > 1 and scores[1].argmax() != winner:
        if scores[1].max() >= MIN_SPECIES_SCORE or score < 0.50:
            return result

    # Strong species evidence can recover a family missed by the coarse classifier.
    if family in result:
        if scores[0, winner] < MIN_SPECIES_SCORE:
            return result
    elif score < 0.70:
        return result
    return {family: max(broad.get(family, 0), score), label: score}


def predictions(logits):
    if not np.isfinite(logits).all():
        raise RuntimeError("Non-finite CLIP logits")
    context = classify_labels(logits, CATEGORY_LABELS, MIN_SCORE)
    events = classify_labels(logits, CATEGORY_LABELS + list(EVENT_PROMPTS), MIN_SCORE)
    categories = context.copy()
    if any(events.get(label, 0) >= 0.35 for label in EVENT_PROMPTS):
        categories = events
        # An event may dominate the scene, but people remain searchable.
        for label in ("person", "people", "crowd", "night"):
            if label in context:
                categories[label] = context[label]
    # Separate topic families keep regional additions from drowning out existing scenes.
    baseline = CATEGORY_LABELS + list(EVENT_PROMPTS)
    scene = classify_labels(logits, baseline + SCENE_TOPICS, 0)
    search = classify_labels(logits, baseline + list(SEARCH_GROUPS), 0.35)
    categories.update({label: score for label, score in scene.items() if label in SCENE_TOPICS and score >= 0.35})
    categories.update({label: score for label, score in search.items() if label in SEARCH_GROUPS})
    for group in MACRO_GROUPS:
        categories.pop(group, None)
    # Religious objects and clothing alone are weak evidence of a place of worship.
    if categories.get("religiousSite", 0) < 0.50 and not {"architecture", "building"}.intersection(context):
        categories.pop("religiousSite", None)
    best = macro_subject(logits, scene)
    if best:
        categories.pop("animal", None)
    best.update({label: score for label, score in categories.items() if label not in DETAIL_ONLY})
    # Composition and lighting describe the full frame, not a central crop.
    styles = classify_labels(logits, baseline + PHOTO_LABELS, 0.50, multi_view=False)
    best.update({label: score for label, score in styles.items() if label in PHOTO_LABELS})
    visited = set()
    for parent, labels in REFINEMENT_GROUPS.items():
        if parent == "animal" and any(categories.get(g, 0) >= ANIMAL_GATE for g in ("bird", "fish")):
            continue
        living = parent in LIVING_GATE_LABELS
        gate = ANIMAL_GATE if living else REFINEMENT_GATE
        if categories.get(parent, 0) < gate or tuple(labels) in visited:
            continue
        visited.add(tuple(labels))
        # Allow abstention instead of forcing a species from an unrelated list.
        choices = [*labels, f"other {parent}"]
        # Keep uncertain landmarks and inferred actions out of search results.
        threshold = max(MIN_SPECIES_SCORE, 0.70) if parent in DETAIL_ONLY else MIN_SPECIES_SCORE
        candidates = classify_labels(logits, choices, threshold, living)
        other = candidates.pop(normalize_tag(choices[-1]), 0)
        if other >= max(candidates.values(), default=0):
            continue
        if parent in {"religiousSite", "building", "architecture"}:
            candidates = {label: score for label, score in candidates.items()
                          if label not in REFINEMENT_GROUPS["religiousSite"] or score >= 0.70}
        if parent in {"caucasusLandmark", "levantLandmark"} and len(logits) > 1:
            # A location should survive a change in framing.
            crop = classify_labels(logits[1:2], choices, threshold)
            candidates = {label: score for label, score in candidates.items() if label in crop}
        selected = filter_competitive(candidates.items(), threshold)
        for label, score in top_labels(selected, 1 if living else MAX_SPECIES_PER_GROUP):
            best[label] = max(best.get(label, 0), score)

    tags = dict(top_labels(best.items(), MAX_TAGS))
    return {"tags": list(tags), "scores": tags}


def analyze(image):
    result = predictions(image_logits(image))
    result["moderation"] = moderator.predict(image)
    return result


@app.get("/health")
def health() -> dict:
    return {"ok": True, "device": getattr(backend, "DEVICE", "cpu"), "model": MODEL, "schema": 5, "moderation_model": MODERATION_MODEL}


@app.post("/tag")
def tag_image(image: UploadFile = File(...), response_schema: int = Form(5, alias="schema")) -> dict:
    with inference_lock:
        try:
            with Image.open(image.file) as source:
                pil = source.convert("RGB")
        except (OSError, ValueError, Image.DecompressionBombError) as exc:
            raise HTTPException(422, "Cannot decode image") from exc
        if response_schema != 5:
            raise HTTPException(422, "Expected schema 5")
        return analyze(pil)
