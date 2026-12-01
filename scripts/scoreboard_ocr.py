import re
import sys

import torch


def main() -> int:
    if len(sys.argv) != 3 or not torch.cuda.is_available():
        print('GPU OCR nije dostupan.', file=sys.stderr)
        return 1

    import easyocr

    reader = easyocr.Reader(
        ['en'],
        gpu='cuda:0',
        model_storage_directory=sys.argv[2],
        user_network_directory=f'{sys.argv[2]}/user_network',
        download_enabled=False,
        verbose=False,
    )
    results = reader.readtext(sys.argv[1], allowlist='0123456789:', detail=1)
    candidates = [(text, confidence) for _, text, confidence in results if confidence >= 0.3]

    for text, _ in sorted(candidates, key=lambda item: item[1], reverse=True):
        match = re.search(r'(?<!\d)\d{1,3}:[0-5]\d(?!\d)', text)
        if match:
            print(match.group())
            return 0

    print('Sat nije prepoznat.', file=sys.stderr)
    return 2


if __name__ == '__main__':
    raise SystemExit(main())
