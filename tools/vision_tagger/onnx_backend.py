import json
import os
from pathlib import Path

import numpy as np
import onnxruntime as ort

from labels import VOCAB

directory = Path(os.environ["VISION_ARTIFACT_DIR"])
config = json.loads((directory / "config.json").read_text())
siglip = config["siglip"]
size = config["size"]
mean = np.array(config["mean"], dtype=np.float32)
std = np.array(config["std"], dtype=np.float32)
with np.load(directory / "text.npz", allow_pickle=False) as archive:
    if archive["labels"].tolist() != VOCAB:
        raise ValueError("Vocabulary mismatch. Re-export vision artifacts.")
    text = archive["features"]
    scale = float(archive["scale"])
    bias = float(archive["bias"])

options = ort.SessionOptions()
options.intra_op_num_threads = int(os.getenv("OMP_NUM_THREADS", "2"))
options.inter_op_num_threads = 1
options.add_session_config_entry("session.intra_op.allow_spinning", "0")
options.enable_cpu_mem_arena = False
filename = os.getenv("VISION_ONNX_FILE", "vision.onnx")
session = ort.InferenceSession(str(directory / filename), options, providers=["CPUExecutionProvider"])
model_name = config["repo"] + "/" + filename


def preprocess(image):
    if siglip:
        image = image.resize((size, size), config["resample"])
    else:
        # CLIP resizes the short side then takes the centre square.
        w, h = image.size
        width, height = size * w // min(w, h), size * h // min(w, h)
        x, y = (width - size) // 2, (height - size) // 2
        image = image.resize((width, height), config["resample"])
        image = image.crop((x, y, x + size, y + size))
    pixels = np.asarray(image, dtype=np.float32) / 255.0
    return ((pixels - mean) / std).transpose(2, 0, 1)


def logits(views):
    pixels = np.ascontiguousarray(np.stack([preprocess(view) for view in views]))
    features, = session.run(None, {"pixels": pixels})
    return (features @ text) * scale + bias
