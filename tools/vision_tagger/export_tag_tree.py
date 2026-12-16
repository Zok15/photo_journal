"""Run python3 tools/vision_tagger/export_tag_tree.py after editing the vocabulary."""
import json
from pathlib import Path

from labels import PHOTO_GROUPS, REFINEMENT_GROUPS, normalize_tag

OUTPUT = Path(__file__).resolve().parents[2] / "resources/tag-tree.json"

# Routing prompts can overlap. Give each tag a single path in the filter.
BRANCHES = {
    "animal": "bird fish insect arachnid amphibian reptile marineLife mollusk pet animalYoung animalBehavior wildlifeSigns",
    "pet": "petCare dog cat",
    "dog": "puppy domesticDog",
    "cat": "kitten domesticCat",
    "plant": "flower tree grass botany",
    "nature": "landscape water weather sky geology ecology fungus",
    "landscape": "forest mountain field desert alpineLandscape aridLandscape",
    "water": "lake river sea seaside beach wetland freshwaterHabitat ice",
    "sky": "cloud cloudscape astronomy",
    "weather": "snow",
    "architecture": "building bridge architecturalDetail architecturalStyle residentialArchitecture caucasusArchitecture middleEasternArchitecture",
    "building": "religiousSite",
    "bridge": "bridgeDesign",
    "railway": "railwayTracks",
    "car": "convertible raceCar sportsCar vintageCar limousine",
    "tree": "treeBark oakLeaf",
    "city": "urbanScene street urbanInfrastructure urbanDetail abandonedPlace construction market parkland",
    "street": "streetLife",
    "urbanInfrastructure": "road roadInfrastructure coastalInfrastructure railway",
    "travel": "historicSite caucasusLandmark levantLandmark",
    "vehicle": "boat train airplane car bus bicycle motorcycle publicTransport",
    "people": "person crowd portrait occupation socialInteraction dailyActivity childhood",
    "person": "facialExpression",
    "clothing": "accessories jewelry",
    "food": "drink baking freshProduce spices regionalCuisine",
    "sport": "winterSports waterSports",
    "outdoorActivity": "campingGear",
    "performingArts": "dance firePerformance music concert performer",
    "firePerformance": "fireShow",
    "fire": "flame smoke",
    "celebration": "festival ceremony fireworks",
    "visualArt": "handicrafts traditionalCraft",
    "electronics": "phone computer",
    "timeOfDay": "daytime night sunrise sunset",
    "photography": "macro closeup photographicEffect photographyEquipment camera " + " ".join(PHOTO_GROUPS),
    "lighting": "stageLighting",
    "camera": "iso shutter focalLength nikon canon sony fujifilm olympus panasonic leica pentax hasselblad",
    "iso": "isoLow isoMedium isoHigh isoVeryHigh",
    "shutter": "shutterVeryFast shutterFast shutterHandheld shutterSlow shutterLongExposure",
    "focalLength": "focalWide focalStandard focalPortrait focalTelephoto focalSuperTelephoto",
    "month": "january february march april may june july august september october november december",
}


def build_tree():
    parents = {}

    def add(parent, children):
        for child in children:
            name = normalize_tag(child)
            if name != parent:
                parents.setdefault(name, parent)

    for groups in (BRANCHES, PHOTO_GROUPS):
        for key, words in groups.items():
            add(key, words.split())
    # A mosque is both a building and a religious site. Prefer the deeper path.
    add("religiousSite", REFINEMENT_GROUPS["religiousSite"])
    # pet shares the mammal prompt, and night/daytime share the time prompt.
    # Using those aliases as parents would put wild animals under pets.
    for key, values in REFINEMENT_GROUPS.items():
        if key not in {"pet", "night", "daytime", "plant", "people", "architecture"}:
            add(key, values)

    tree = {}
    for child, parent in sorted(parents.items()):
        seen = {child}
        node = parent
        while node in parents:
            if node in seen:
                raise ValueError(f"Cycle at {node}")
            seen.add(node)
            node = parents[node]
        tree.setdefault(parent, []).append(child)
    return tree


if __name__ == "__main__":
    OUTPUT.write_text("{\n" + ",\n".join(
        f'  "{name}": {json.dumps(tags)}' for name, tags in sorted(build_tree().items())
    ) + "\n}\n")
