import unittest

from scripts.scoreboard_ocr import select_clock


def reading(text, confidence, left, top, right, bottom):
    return ([[left, top], [right, top], [right, bottom], [left, bottom]], text, confidence)


class SelectClockTest(unittest.TestCase):
    def test_adds_second_half_stoppage_time(self):
        results = [
            reading('90:00', 0.99, 59, 27, 101, 43),
            reading('11:10', 0.95, 59, 49, 101, 65),
            reading('2:30', 0.98, 170, 49, 220, 65),
        ]

        self.assertEqual('101:10', select_clock(results))

    def test_adds_first_half_stoppage_time(self):
        results = [
            reading('45:00', 0.97, 59, 27, 101, 43),
            reading('2:12', 0.92, 59, 49, 101, 65),
        ]

        self.assertEqual('47:12', select_clock(results))

    def test_does_not_add_an_unrelated_clock(self):
        results = [
            reading('90:00', 0.99, 59, 27, 101, 43),
            reading('11:10', 0.95, 200, 49, 242, 65),
        ]

        self.assertEqual('90:00', select_clock(results))

    def test_uses_normal_clock_without_a_stoppage_row(self):
        results = [
            reading('24:43', 0.94, 59, 27, 101, 43),
            reading('0:01', 0.2, 59, 49, 101, 65),
        ]

        self.assertEqual('24:43', select_clock(results))

    def test_returns_none_when_no_clock_is_detected(self):
        self.assertIsNone(select_clock([reading('BOU', 0.99, 0, 0, 40, 20)]))


if __name__ == '__main__':
    unittest.main()
