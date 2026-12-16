import torch
from transformers import CLIPModel, CLIPProcessor

from labels import VOCAB, prompt

DEVICE = "cuda" if torch.cuda.is_available() else "cpu"
MODEL = "openai/clip-vit-base-patch32"
processor = CLIPProcessor.from_pretrained(MODEL)
model = CLIPModel.from_pretrained(MODEL).to(DEVICE).eval()

siglip = False
model_name = MODEL

@torch.inference_mode()
def encode_vocabulary():
    batches = []
    for start in range(0, len(VOCAB), 64):
        prompts = [prompt(label) for label in VOCAB[start:start + 64]]
        inputs = processor(text=prompts, padding=True, return_tensors="pt").to(DEVICE)
        batches.append(model.get_text_features(**inputs))
    return torch.nn.functional.normalize(torch.cat(batches), dim=-1).T.contiguous()


TEXT_FEATURES = encode_vocabulary()


@torch.inference_mode()
def logits(views):
    inputs = processor(images=views, return_tensors="pt").to(DEVICE)
    features = torch.nn.functional.normalize(model.get_image_features(**inputs), dim=-1)
    return ((features @ TEXT_FEATURES) * model.logit_scale.exp()).cpu().numpy()
