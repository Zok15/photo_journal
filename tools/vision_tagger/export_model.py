"""Offline deployment artifact builder. Needs PyTorch only at export time."""
import json
import os
import sys
from pathlib import Path

import numpy as np
import torch
from onnxruntime.quantization import QuantType, quantize_dynamic
from transformers import AutoModel, AutoProcessor

from labels import VOCAB, prompt

MODELS = {
    "b32": "openai/clip-vit-base-patch32",
    "b16": "openai/clip-vit-base-patch16",
    "siglip2": "google/siglip2-base-patch16-224",
}


class Vision(torch.nn.Module):
    def __init__(self, model):
        super().__init__()
        self.model = model

    def forward(self, pixels):
        features = self.model.get_image_features(pixel_values=pixels)
        return torch.nn.functional.normalize(features, dim=-1)


@torch.no_grad()
def export(name):
    repo = MODELS[name]
    siglip = name == "siglip2"
    out = Path(os.getenv("VISION_EXPORT_DIR", "/artifacts")) / (name + "-v6")
    out.mkdir(parents=True, exist_ok=True)
    processor = AutoProcessor.from_pretrained(repo, use_fast=False)
    model = AutoModel.from_pretrained(repo, attn_implementation="eager").eval()
    features = []
    for i in range(0, len(VOCAB), 32):
        prompts = [prompt(label) for label in VOCAB[i:i+32]]
        if siglip:
            prompts = [prompt.lower() for prompt in prompts]
        batch = processor.tokenizer(
            prompts, padding="max_length" if siglip else True,
            max_length=64 if siglip else None, return_tensors="pt",
        )
        features.append(model.get_text_features(**batch))
    text = torch.nn.functional.normalize(torch.cat(features), dim=-1)
    np.savez(out / "text.npz", labels=VOCAB, features=text.T.contiguous().numpy(),
             scale=model.logit_scale.exp().item(),
             bias=model.logit_bias.item() if siglip else 0)
    ip = processor.image_processor
    config = dict(repo=repo, siglip=siglip, mean=ip.image_mean, std=ip.image_std,
                  resample=int(ip.resample), size=model.config.vision_config.image_size)
    (out / "config.json").write_text(json.dumps(config))
    size = config["size"]
    fp = str(out / "vision.onnx")
    torch.onnx.export(Vision(model).eval(), torch.zeros(2, 3, size, size), fp,
                      input_names=["pixels"], output_names=["embeddings"],
                      dynamic_axes={"pixels": {0: "batch"}, "embeddings": {0: "batch"}},
                      opset_version=17)
    if "--int8" in sys.argv:
        # Full-range dynamic INT8 severely distorted CLIP logits on AVX2.
        quantize_dynamic(fp, str(out / "vision-avx2.onnx"), weight_type=QuantType.QInt8,
                         per_channel=True, reduce_range=True,
                         op_types_to_quantize=["MatMul", "Gemm"])
    print("Exported", repo, out, flush=True)


if __name__ == "__main__":
    export(sys.argv[1])
