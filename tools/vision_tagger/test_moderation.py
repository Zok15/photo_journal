import unittest
from unittest.mock import patch

import numpy as np
from PIL import Image

from app import moderator
from moderation import MODEL, SPEC, prepare, views


class ModerationTest(unittest.TestCase):
    image = Image.new("RGB", (40, 20), "white")

    def test_real_model_contract(self):
        result = moderator.predict(self.image)
        self.assertEqual(result["version"], SPEC["revision"])
        self.assertEqual(list(result["scores"]), SPEC["labels"])
        self.assertTrue(all(0 <= s <= 1 for s in result["scores"].values()))

    def test_invalid_predictions_fail(self):
        for value in [np.nan, -1, 1.01]:
            with patch.object(moderator.session, "run", return_value=[np.full(len(SPEC["labels"]), value)]):
                with self.assertRaises(ValueError):
                    moderator.predict(self.image)

    @unittest.skipUnless(MODEL == "notsosafety-small", "Small preprocessing")
    def test_letterbox_and_panorama_bound(self):
        pixels = prepare(self.image, 32)
        self.assertAlmostEqual(pixels[0, 0, 0], 0, delta=0.004)
        self.assertEqual(pixels[16, 16, 0], 1)
        self.assertEqual(len(list(views(self.image))), 1)
        for shape in [(1, 1000), (1000, 1)]:
            self.assertLessEqual(len(list(views(Image.new("RGB", shape)))), 9)
