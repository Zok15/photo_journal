import os
import re

from search_topics import EXTRA_DETAILS, PHOTO_GROUPS, SEARCH_GROUPS

EVENT_PROMPTS = {
    "fire": "fire", "flame": "flames", "smoke": "smoke",
    "fireShow": "a fire show", "firePerformance": "a fire performer spinning flames",
    "performer": "a stage performer", "festival": "a festival",
    "concert": "a live concert", "dance": "a dance performance",
    "stageLighting": "colorful stage lighting", "fireworks": "fireworks",
}


def prompt(label):
    if label in CATEGORY_LABELS:
        description = label
    else:
        words = re.sub(r"([a-z])([A-Z])", r"\1 \2", label).lower()
        description = EVENT_PROMPTS.get(label, SUBJECT_PROMPTS.get(label, words))
    return f"This is a photo of {description}."


# Stage 1: broad categories.
CATEGORY_LABELS = [
    # Living entities
    "animal", "bird", "fish", "insect", "pet", "reptile", "amphibian",
    "person", "people", "portrait", "crowd",
    "clothing", "food", "season", "timeOfDay",
    "plant", "flower", "tree", "grass",
    # Environments and scenes
    "nature", "landscape", "forest", "mountain", "field", "park", "garden", "desert",
    "beach", "sea", "lake", "river", "snow", "sky", "cloud",
    "city", "street", "road", "building", "architecture", "bridge", "indoorScene", "outdoorScene",
    "indoor", "outdoor", "daytime", "night",
    # Object families
    "vehicle", "bicycle", "motorcycle", "car", "bus", "train", "airplane", "boat",
    "drink", "furniture", "electronics", "computer", "phone", "camera",
    "book", "bag", "toy", "sign", "text", "document",
    # Visual style/meta
    "macro", "closeup",
]

# Stage 2: species-level labels by zoological group.
MAMMAL_SPECIES_LABELS = """
    dog cat horse cow sheep goat pig deer fox wolf bear rabbit squirrel hedgehog raccoon otter
    dolphin whale seal monkey ape elephant tiger lion zebra giraffe kangaroo hyrax mongoose meerkat
    badger weasel ferret mink hare marmot chipmunk beaver porcupine hamster mouse rat nutria
    capybara bat jackal coyote hyena wildBoar gazelle antelope ibex mountainGoat bison buffalo moose
    reindeer camel llama alpaca donkey rhinoceros hippopotamus gorilla chimpanzee baboon lemur panda
    koala sloth leopard cheetah lynx jaguar cougar walrus seaLion
""".split()

BIRD_SPECIES_LABELS = """
    eagle owl hawk duck goose swan pigeon sparrow crow seagull parrot chicken rooster turkey
    kingfisher heron stork pelican flamingo woodpecker falcon kite magpie raven cormorant egret
    craneBird ibis spoonbill bittern nightHeron hoopoe beeEater rollerBird wagtail starling myna
    jackdaw rook jay finch goldfinch robin blackbird thrush titmouse swallow swift lark warbler
    bulbul sunbird hummingbird cardinal dove kestrel osprey vulture buzzard harrier penguin ostrich
    peacock pheasant quail guineaFowl grebe coot moorhen sandpiper plover avocet tern puffin
    albatross gannet mandarinDuck
""".split()

FISH_SPECIES_LABELS = """
    salmon trout carp catfish goldfish shark ray tuna pike perch eel clownfish angelfish lionfish
    swordfish koi pufferfish
""".split()

INSECT_SPECIES_LABELS = """
    butterfly bee dragonfly ant beetle grasshopper mosquito moth bumblebee wasp hornet fly hoverfly
    ladybug mantis cricket cicada damselfly caterpillar aphid lacewing firefly stickInsect weevil
    stagBeetle
""".split()

REPTILE_SPECIES_LABELS = """
    lizard snake turtle crocodile gecko iguana chameleon skink monitorLizard tortoise alligator
    cobra pythonSnake viper
""".split()

AMPHIBIAN_SPECIES_LABELS = """
    frog toad salamander newt treeFrog axolotl
""".split()

LANDSCAPE_LABELS = """
    mountain forest beach desert river lake waterfall countryside cityscape seascape snowyLandscape
    sunsetSky valley hills meadow vineyard canyon glacier island coastline cliff dunes wetland
    volcano
""".split()

BUILDING_LABELS = """
    house apartmentBuilding skyscraper officeBuilding bridge church castle temple tower interior
    exterior cathedral mosque synagogue monastery palace fortress lighthouse museum stadium hotel
    cottage cabin barn windmill
""".split()

SEASON_LABELS = """
    spring summer autumn winter
""".split()

TIME_OF_DAY_LABELS = """
    dawn morning afternoon evening night sunrise sunset
""".split()

PEOPLE_LABELS = """
    man woman boy girl baby child teenager adult elderlyPerson
""".split()

CLOTHING_LABELS = """
    coat jacket dress shirt tShirt sweater jeans shorts skirt suit uniform hat cap scarf glasses
    boots sneakers costume traditionalDress weddingDress swimsuit raincoat gloves sunglasses helmet
    sandals
""".split()

FOOD_LABELS = """
    fruit vegetable meat fishDish salad soup bread pasta pizza burger cake dessert coffee tea cheese
    egg seafood sushi sandwich pastry chocolate iceCream pancakes dumplings kebab rice noodles
    barbecue
""".split()

FLOWER_LABELS = """
    rose tulip lily sunflower daisy orchid lavender lotus cherryBlossom hibiscus peony poppy jasmine
    magnolia camellia marigold chrysanthemum iris violet petunia begonia carnation geranium
    hydrangea azalea rhododendron dahlia gladiolus zinnia aster anemone bluebell buttercup cosmos
    freesia gardenia gerbera hyacinth lilac morningGlory narcissus pansy primrose ranunculus
    snapdragon verbena wisteria yarrow snowdrop crocus hellebore winterAconite scilla muscari
    lungwort pasqueFlower coltsfoot dandelion clover cornflower forgetMeNot foxglove lilyOfTheValley
    cyclamen lupine daffodil bougainvillea waterLily wildOrchid protea thistle oleander mimosaFlower
    almondBlossom appleBlossom dogwoodFlower clematis echinacea
""".split()

# Search topics.
TOPIC_GROUPS = {
    "marineLife": "jellyfish octopus squid crab lobster shrimp starfish seaUrchin coral seaAnemone seahorse",
    "arachnid": "spider scorpion tick spiderWeb",
    "mollusk": "snail slug seashell",
    "fungus": "mushroom toadstool bracketFungus lichen",
    "botany": "cactus succulent fern moss bamboo palmTree ivy reeds waterLily wildflowers berries seedPod pineCone",
    "weather": "rain thunderstorm lightning rainbow fog mist hail frost icicles snowfall blizzard dustStorm",
    "astronomy": "moon crescentMoon fullMoon starrySky milkyWay aurora eclipse starTrails",
    "geology": "rockFormation boulder cave stalactite cliff canyon volcanicRock saltFlats sandDunes",
    "water": "waterfall stream rapids pond reservoir lagoon wetland waves shoreline reflection ripple waterDroplet",
    "urbanScene": "oldTown skyline alley courtyard square promenade boulevard crosswalk sidewalk waterfront suburb rooftop traffic streetMarket",
    "architecturalDetail": "archway columns dome spire balcony facade doorway window stainedGlass staircase mosaic carvedStone wroughtIron tileRoof",
    "historicSite": "ruins archaeologicalSite fortress cityWall cityGate aqueduct amphitheater monument cemetery tomb",
    "religiousSite": "church cathedral mosque synagogue monastery temple chapel minaret bellTower shrine",
    "industry": "factory warehouse constructionSite crane machinery powerPlant windTurbine dam powerLines quarry shipyard",
    "agriculture": "farm barn vineyard orchard greenhouse wheatField pasture tractor hayBale harvest",
    "publicTransport": "tram subway trolleybus railwayStation busStop funicular cableCar skiLift ferry taxi",
    "sport": "football basketball volleyball tennis rugby baseball gymnastics athletics boxing wrestling martialArts skating skateboarding cycling swimming skiing snowboarding surfing climbing horseRiding",
    "outdoorActivity": "hiking camping mountaineering fishing kayaking rafting sailing paragliding scubaDiving trailRunning",
    "celebration": "wedding birthday parade carnival graduation procession fair masquerade",
    "music": "musician singer band orchestra choir guitar violin drums piano saxophone flute trumpet accordion",
    "performingArts": "ballet theater circus acrobatics juggling streetPerformance puppetShow",
    "visualArt": "painting drawing mural graffiti sculpture statue installationArt pottery embroidery handicraft",
    "interiorDesign": "livingRoom bedroom kitchen bathroom diningRoom hallway library office lobby restaurant cafe workshop",
    "market": "bazaar fruitStand fleaMarket streetFood souvenirShop bakery fishMarket",
    "urbanInfrastructure": "fountain streetLamp bench fence stairs tunnel railwayTracks pier lighthouse harbor marina playground ferrisWheel",
    "travel": "airport trainStation luggage campsite hotel resort touristAttraction observationDeck",
    "photographicEffect": "silhouette bokeh motionBlur longExposure lightTrails lensFlare backlight doubleExposure blackAndWhite aerialView panorama",
}

# The keys match existing categories, so these need no extra top-level prompt.
DETAIL_GROUPS = {
    "tree": "oakTree pineTree birchTree mapleTree willowTree oliveTree eucalyptus palmTree cypress cedarTree autumnLeaves treeTrunk",
    "sky": "sunrise sunset stormClouds starrySky rainbow moon contrail",
    "mountain": "snowyPeak glacier mountainRange summit mountainPass skiSlope alpineMeadow",
    "forest": "woodlandTrail rainforest pineForest autumnForest forestClearing",
    "vehicle": "truck van tractor tram taxi ambulance fireEngine bulldozer excavator raceCar",
    "boat": "sailboat yacht fishingBoat cruiseShip cargoShip canoe kayak ferry speedboat rowboat",
    "airplane": "airliner helicopter glider hotAirBalloon propellerPlane",
    "drink": "coffee tea wine beer cocktail juice lemonade",
    "furniture": "chair armchair sofa bed table bookshelf cabinet desk wardrobe",
    "electronics": "laptop tablet television headphones speaker keyboard monitor drone",
    "toy": "doll teddyBear buildingBlocks toyCar kiteToy",
}

SCENE_TOPICS = list(TOPIC_GROUPS)
TOPIC_GROUPS.update(SEARCH_GROUPS)
# These headings are useful for routing, but require a specific detail before tagging.
DETAIL_ONLY = {
    "animalYoung", "animalBehavior", "petCare", "caucasusLandmark", "levantLandmark",
    "facialExpression", "occupation", "dailyActivity", "socialInteraction",
    "material", "texture", "wildlifeSigns", "regionalCuisine",
}
PHOTO_LABELS = list(dict.fromkeys(" ".join(PHOTO_GROUPS.values()).split()))

SUBJECT_PROMPTS = {
    "mantis": "a praying mantis insect with folded front legs",
    "stickInsect": "a thin twig-like walking stick insect",
    "socialInteraction": "people interacting with each other",
    "occupation": "a person at work", "facialExpression": "an expressive human face",
    "wildlifeSigns": "tracks or a nest left by wildlife",
    "animalBehavior": "wildlife in action", "animalYoung": "a baby animal",
    "caucasusLandmark": "a famous landmark in the Caucasus mountains",
    "levantLandmark": "a famous historic landmark in the Middle East",
    "tbilisiBalcony": "a carved wooden balcony in old Tbilisi",
    "svanTower": "a medieval stone tower in Svaneti, Georgia",
    "caucasianTur": "a Caucasian tur wild mountain goat",
    "bmx": "a BMX bicycle", "goBoard": "a game of Go with black and white stones",
    "mole": "a small burrowing mole animal", "kiwiFruit": "a kiwi fruit",
    "seal": "a seal marine mammal", "crane": "a construction crane",
    "jay": "a jay bird", "bass": "a bass fish", "swift": "a swift bird",
    "rockDove": "a rock dove bird", "ruffSandpiper": "a ruff shorebird",
    "ibis": "an ibis bird", "titmouse": "a titmouse bird",
    "greatTit": "a great tit bird",
    "fanHandheld": "a handheld folding fan", "flashPhotography": "a scene lit by camera flash",
    "lowKey": "a low key photograph with deep shadows",
    "highKey": "a high key photograph with a bright background",
    "overheadView": "a subject seen directly from above",
    "birdsEyeView": "a landscape seen from above",
    "wormsEyeView": "a scene looking up from the ground",
    "freezeMotion": "a fast moving subject frozen in midair",
    "stillLife": "a still life arrangement of objects",
    "hyrax": "a rock hyrax, also called a rock dassie",
    "mongoose": "a mongoose with a long body and a long tail",
    "craneBird": "a crane bird", "kite": "a kite bird of prey", "ray": "a stingray fish",
    "rollerBird": "a European roller bird", "bat": "a flying mammal bat",
    "fly": "a housefly insect", "pythonSnake": "a python snake", "kiteToy": "a flying kite",
    "botany": "plant foliage", "photographicEffect": "an artistic photographic effect",
    "astronomy": "astronomical objects in the night sky", "sport": "a sporting event",
    "geology": "natural geological rock formations", "industry": "an industrial site",
}

REFINEMENT_GROUPS = {
    "bird": BIRD_SPECIES_LABELS,
    "fish": FISH_SPECIES_LABELS,
    "insect": INSECT_SPECIES_LABELS,
    "reptile": REPTILE_SPECIES_LABELS,
    "amphibian": AMPHIBIAN_SPECIES_LABELS,
    "animal": MAMMAL_SPECIES_LABELS,
    "pet": MAMMAL_SPECIES_LABELS,
    "landscape": LANDSCAPE_LABELS,
    "building": BUILDING_LABELS,
    "architecture": BUILDING_LABELS,
    "season": SEASON_LABELS,
    "timeOfDay": TIME_OF_DAY_LABELS,
    "daytime": TIME_OF_DAY_LABELS,
    "night": TIME_OF_DAY_LABELS,
    "person": PEOPLE_LABELS,
    "people": PEOPLE_LABELS,
    "clothing": CLOTHING_LABELS,
    "food": FOOD_LABELS,
    "flower": FLOWER_LABELS,
    **{key: labels.split() for key, labels in (TOPIC_GROUPS | DETAIL_GROUPS).items()},
}

for parent, extra in EXTRA_DETAILS.items():
    REFINEMENT_GROUPS[parent].extend(extra.split())

# Shared groups are extended once. Plants also include non-flowering subjects.
REFINEMENT_GROUPS["plant"] = list(dict.fromkeys(FLOWER_LABELS + REFINEMENT_GROUPS["botany"]))

LIVING_GATE_LABELS = {"animal", "pet", "bird", "fish"}
# These families compete for the same macro subjects.
MACRO_GROUPS = ("insect", "reptile", "amphibian", "arachnid", "marineLife", "mollusk")
MACRO_PARENT = {label: group for group in MACRO_GROUPS for label in REFINEMENT_GROUPS[group]}
MACRO_CHOICES = [*MACRO_PARENT, *(f"other {group}" for group in MACRO_GROUPS)]

MIN_SCORE = float(os.getenv("VISION_TAGGER_MIN_CONFIDENCE", "0.20"))
MIN_SPECIES_SCORE = float(os.getenv("VISION_TAGGER_SPECIES_MIN_CONFIDENCE", "0.28"))
ANIMAL_GATE = float(os.getenv("VISION_TAGGER_ANIMAL_GATE", "0.24"))
REFINEMENT_GATE = float(os.getenv("VISION_TAGGER_REFINEMENT_GATE", str(ANIMAL_GATE)))
SPECIES_RELATIVE_GATE = float(os.getenv("VISION_TAGGER_SPECIES_RELATIVE_GATE", "0.72"))
MAX_SPECIES_PER_GROUP = int(os.getenv("VISION_TAGGER_MAX_SPECIES_PER_GROUP", "3"))
MAX_TAGS = int(os.getenv("VISION_TAGGER_MAX_TAGS", "10"))
ENABLE_MULTI_VIEW = os.getenv("VISION_TAGGER_ENABLE_MULTI_VIEW", "1").strip().lower() not in {
    "0", "false", "no", "off"
}


def to_camel(label: str) -> str:
    value = re.sub(r"([a-z0-9])([A-Z])", r"\1 \2", str(label).strip())
    words = [part.lower() for part in re.split(r"[^A-Za-z0-9]+", value) if part]
    if not words:
        return ""

    return words[0] + "".join(w[:1].upper() + w[1:] for w in words[1:])


def build_tag_alias_map() -> dict:
    aliases = {}
    all_labels = [*CATEGORY_LABELS, *EVENT_PROMPTS, *TOPIC_GROUPS, *PHOTO_LABELS]
    all_labels.extend(label for labels in REFINEMENT_GROUPS.values() for label in labels)

    for label in all_labels:
        key = re.sub(r"[^A-Za-z0-9]+", "", str(label)).lower()
        canonical = to_camel(label)
        if key and canonical:
            aliases[key] = canonical

    return aliases


TAG_ALIAS_MAP = build_tag_alias_map()


def normalize_tag(label: str) -> str:
    collapsed = re.sub(r"[^A-Za-z0-9]+", "", str(label)).lower()
    if collapsed in TAG_ALIAS_MAP:
        return TAG_ALIAS_MAP[collapsed]

    return to_camel(label)


VOCAB = list(dict.fromkeys(CATEGORY_LABELS + list(EVENT_PROMPTS) + list(TOPIC_GROUPS) + PHOTO_LABELS + [
    f"other {parent}" for parent in REFINEMENT_GROUPS
] + [
    label for group in REFINEMENT_GROUPS.values() for label in group
]))
INDEX = {label: i for i, label in enumerate(VOCAB)}
