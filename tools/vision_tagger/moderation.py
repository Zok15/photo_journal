from math import ceil

import numpy as np
import onnxruntime as ort
from PIL import Image

from prepare_moderation import MODEL, SPEC, WEIGHTS, verify


def prepare(image, size):
    if MODEL == "swiftformer-s":
        return np.asarray(image.resize((size, size), Image.Resampling.BILINEAR), dtype=np.float32)
    # The Small graph expects a grey letterbox and pixels in [-1, 1].
    scale = size / max(image.size)
    w, h = (max(1, round(dim * scale)) for dim in image.size)
    canvas = Image.new("RGB", (size, size), (128, 128, 128))
    canvas.paste(image.resize((w, h), Image.Resampling.BICUBIC), ((size-w)//2, (size-h)//2))
    return np.asarray(canvas, dtype=np.float32) / 127.5 - 1


def views(image):
    yield image
    # Preserve detail on panoramas with overlapping square tiles.
    width, height = image.size
    side = min(width, height)
    if MODEL != "notsosafety-small" or max(width, height) <= 2.5 * side:
        return
    end = max(width, height) - side
    steps = min(7, ceil(end / (side * 0.75)))
    for i in range(steps + 1):
        offset = round(i * end / steps)
        x, y = (offset, 0) if width > height else (0, offset)
        yield image.crop((x, y, x+side, y+side))


class Moderator:
    def __init__(self):
        verify(WEIGHTS)
        options = ort.SessionOptions()
        options.intra_op_num_threads = 2
        options.inter_op_num_threads = 1
        options.enable_cpu_mem_arena = False
        options.add_session_config_entry("session.intra_op.allow_spinning", "0")
        self.session = ort.InferenceSession(str(WEIGHTS), options, providers=["CPUExecutionProvider"])
        self.input = self.session.get_inputs()[0]

    def predict(self, image):
        scores = np.zeros(len(SPEC["labels"]), dtype=np.float32)
        for view in views(image):
            rgb = prepare(view, self.input.shape[-1])
            batch = np.ascontiguousarray(rgb.transpose(2, 0, 1)[None])
            values = self.session.run(None, {self.input.name: batch})[0].flatten()
            if values.shape != scores.shape or not np.all((0 <= values) & (values <= 1)):
                raise ValueError("Invalid moderation scores")
            scores = np.maximum(scores, values)
        return {"model": MODEL, "version": SPEC["revision"],
                "scores": dict(zip(SPEC["labels"], scores.tolist()))}
