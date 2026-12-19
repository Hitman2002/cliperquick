import re
import sys


CLOCK_PATTERN = re.compile(r'(?<!\d)(\d{1,3}):([0-5]\d)(?!\d)')


def select_clock(results) -> str | None:
    clocks = []
    for box, text, confidence in results:
        if confidence < 0.3 or not (match := CLOCK_PATTERN.search(text)):
            continue

        clocks.append({
            'minutes': int(match.group(1)),
            'seconds': int(match.group(2)),
            'confidence': confidence,
            'left': min(point[0] for point in box),
            'right': max(point[0] for point in box),
            'top': min(point[1] for point in box),
            'bottom': max(point[1] for point in box),
        })

    clocks.sort(key=lambda clock: clock['confidence'], reverse=True)
    for base in clocks:
        if (base['minutes'], base['seconds']) not in ((45, 0), (90, 0)):
            continue

        for added in clocks:
            gap = added['top'] - base['bottom']
            overlap = min(base['right'], added['right']) - max(base['left'], added['left'])
            width = min(base['right'] - base['left'], added['right'] - added['left'])
            if (added is not base and added['minutes'] <= 30
                    and 0 <= gap <= max(8, 2 * (base['bottom'] - base['top']))
                    and overlap >= 0.6 * width):
                return f"{base['minutes'] + added['minutes']}:{added['seconds']:02d}"

    if clocks:
        return f"{clocks[0]['minutes']}:{clocks[0]['seconds']:02d}"

    return None


def main() -> int:
    if len(sys.argv) != 3:
        print('Neispravan OCR poziv.', file=sys.stderr)
        return 1

    import easyocr
    import torch

    gpu = 'cuda:0' if torch.cuda.is_available() else False
    if not gpu:
        torch.set_num_threads(2)

    reader = easyocr.Reader(
        ['en'],
        gpu=gpu,
        model_storage_directory=sys.argv[2],
        user_network_directory=f'{sys.argv[2]}/user_network',
        download_enabled=False,
        verbose=False,
    )
    results = reader.readtext(sys.argv[1], allowlist='0123456789:', detail=1)
    if clock := select_clock(results):
        print(clock)
        return 0

    print('Sat nije prepoznat.', file=sys.stderr)
    return 2


if __name__ == '__main__':
    raise SystemExit(main())
