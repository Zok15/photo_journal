"""Fetch pinned weights and their notices once on the build machine."""
import hashlib
import json
import os
import shutil
import urllib.request
from pathlib import Path

MODEL = os.getenv("MODERATION_MODEL", "notsosafety-small")
SPEC = json.loads(Path(__file__).with_name("models.json").read_text())[MODEL]
DIRECTORY = Path(os.getenv("MODERATION_DIR", "models")) / MODEL / SPEC["revision"]
WEIGHTS = DIRECTORY / "model.onnx"


def verify(path):
    digest = hashlib.sha256()
    with path.open("rb") as stream:
        for block in iter(lambda: stream.read(1024 * 1024), b""):
            digest.update(block)
    if digest.hexdigest() != SPEC["sha256"]:
        raise ValueError(f"Invalid weights: {path}")


if __name__ == "__main__":
    DIRECTORY.mkdir(parents=True, exist_ok=True)
    for filename in [*SPEC["notices"], SPEC["file"]]:
        target = WEIGHTS if filename == SPEC["file"] else DIRECTORY / filename
        if target.exists():
            if target == WEIGHTS:
                verify(target)
            continue
        url = f"https://huggingface.co/{SPEC['repo']}/resolve/{SPEC['revision']}/{filename}"
        temp = target.with_suffix(".partial")
        with urllib.request.urlopen(url, timeout=180) as response, temp.open("wb") as stream:
            shutil.copyfileobj(response, stream)
        if target == WEIGHTS:
            verify(temp)
        temp.replace(target)
