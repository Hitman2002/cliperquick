#!/usr/bin/python3
"""Start or stop only the isolated full-match SRT recorders."""

import subprocess
import sys

PORTS = {10020, 10021, 10022, 10023, 10024, 10025, 10026, 10027}


def main():
    if len(sys.argv) != 3 or not sys.argv[1].isdigit():
        raise SystemExit('Usage: cliper-srt-archive <10020-10027> <start|stop|start-sync>')
    port, action = int(sys.argv[1]), sys.argv[2]
    if port not in PORTS or action not in ('start', 'stop', 'start-sync'):
        raise SystemExit('Port or action is not allowed')

    unit = f'cliperquick-srt-{"sync" if action == "start-sync" else "archive"}@{port}.service'
    subprocess.run(['systemctl', 'enable' if action != 'stop' else 'disable',
                    '--now', unit], check=True)


if __name__ == '__main__':
    main()
