import unittest

import numpy as np

from app import predictions
from labels import INDEX, VOCAB


class PredictionsTest(unittest.TestCase):
    def test_non_finite_scores_are_not_a_clean_result(self):
        with self.assertRaises(RuntimeError):
            predictions(np.full((1, len(VOCAB)), np.nan))

    def test_all_search_groups_are_reachable(self):
        from labels import CATEGORY_LABELS, REFINEMENT_GROUPS, TOPIC_GROUPS
        for parent, labels in REFINEMENT_GROUPS.items():
            with self.subTest(parent=parent):
                self.assertIn(parent, set(CATEGORY_LABELS) | set(TOPIC_GROUPS))
                self.assertEqual(len(labels), len(set(labels)))
                logits = np.zeros((1, len(VOCAB)), dtype=np.float32)
                logits[0, INDEX[parent]] = 16
                logits[0, INDEX[labels[0]]] = 20 if parent in labels else 10
                self.assertIn(labels[0], predictions(logits)["tags"])

    def test_species_can_correct_a_competing_family(self):
        for parent in ("amphibian", "insect", "marineLife", "reptile"):
            with self.subTest(parent=parent):
                logits = np.zeros((2, len(VOCAB)), dtype=np.float32)
                logits[:, INDEX[parent]] = 14
                logits[:, INDEX["arachnid"]] = 11
                logits[:, INDEX["scorpion"]] = 12
                self.assertCountEqual(["arachnid", "scorpion"], predictions(logits)["tags"])

    def test_real_amphibian_can_still_be_tagged(self):
        logits = np.zeros((1, len(VOCAB)), dtype=np.float32)
        logits[0, INDEX["amphibian"]] = 14
        logits[0, INDEX["salamander"]] = 12
        self.assertCountEqual(["amphibian", "salamander"], predictions(logits)["tags"])

    def test_conflicting_macro_views_keep_only_family(self):
        logits = np.zeros((2, len(VOCAB)), dtype=np.float32)
        logits[:, INDEX["insect"]] = 14
        logits[0, INDEX["mantis"]] = 11
        logits[1, INDEX["stickInsect"]] = 12
        self.assertEqual(["insect"], predictions(logits)["tags"])

    def test_unknown_animal_can_remain_generic(self):
        logits = np.zeros((1, len(VOCAB)), dtype=np.float32)
        logits[0, INDEX["animal"]] = 10
        logits[0, INDEX["other animal"]] = 15
        logits[0, INDEX["hedgehog"]] = 12
        self.assertEqual(["animal"], predictions(logits)["tags"])

    def test_style_requires_full_frame_evidence(self):
        logits = np.zeros((2, len(VOCAB)), dtype=np.float32)
        logits[0, INDEX["street"]] = 9
        logits[1, INDEX["leadingLines"]] = 18
        self.assertNotIn("leadingLines", predictions(logits)["tags"])
        logits[0, INDEX["leadingLines"]] = 18
        self.assertIn("leadingLines", predictions(logits)["tags"])

    def test_search_vocabulary_is_distinct_from_moderation(self):
        from labels import PHOTO_LABELS, REFINEMENT_GROUPS, TOPIC_GROUPS, normalize_tag
        labels = set(PHOTO_LABELS) | set(TOPIC_GROUPS)
        labels.update(label for group in REFINEMENT_GROUPS.values() for label in group)
        self.assertNotIn("nudity", VOCAB)
        self.assertEqual(labels, {normalize_tag(label) for label in labels})
        self.assertTrue(labels.issubset(INDEX))

    def test_uncertain_landmark_does_not_displace_outdoor_activity(self):
        logits = np.zeros((1, len(VOCAB)), dtype=np.float32)
        for label, score in {"outdoorActivity": 12, "paragliding": 11, "caucasusLandmark": 16,
                             "mountKazbek": 9, "mountArarat": 9}.items():
            logits[0, INDEX[label]] = score
        tags = predictions(logits)["tags"]
        self.assertIn("paragliding", tags)
        self.assertNotIn("mountKazbek", tags)
        self.assertNotIn("caucasusLandmark", tags)

    def test_conflicting_landmark_views_abstain(self):
        logits = np.zeros((2, len(VOCAB)), dtype=np.float32)
        logits[:, INDEX["levantLandmark"]] = 14
        logits[0, INDEX["westernWall"]] = 11
        logits[1, INDEX["damascusGate"]] = 11
        self.assertNotIn("westernWall", predictions(logits)["tags"])
        logits[1] = logits[0]
        self.assertIn("westernWall", predictions(logits)["tags"])

    def test_competing_animal_predictions_keep_strongest(self):
        logits = np.zeros((2, len(VOCAB)), dtype=np.float32)
        logits[:, INDEX["animal"]] = 14
        logits[0, INDEX["hyrax"]] = 10
        logits[1, INDEX["capybara"]] = 7
        tags = predictions(logits)["tags"]
        self.assertIn("hyrax", tags)
        self.assertNotIn("capybara", tags)

    def test_weak_site_evidence_does_not_turn_a_workshop_into_a_synagogue(self):
        logits = np.zeros((1, len(VOCAB)), dtype=np.float32)
        logits[0, INDEX["furniture"]] = 12
        logits[0, INDEX["religiousSite"]] = 11.6
        logits[0, INDEX["synagogue"]] = 14
        tags = predictions(logits)["tags"]
        self.assertIn("furniture", tags)
        self.assertNotIn("religiousSite", tags)
        self.assertNotIn("synagogue", tags)
