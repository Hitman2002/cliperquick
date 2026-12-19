#!/usr/bin/python3
"""Control only the preconfigured CliperQuick SRT listener slots."""

import fcntl
import subprocess
import sys
import time

FEEDS = {10020: 'feed6', 10021: 'feed7', 10022: 'feed8', 10023: 'feed9', 10024: 'feed10', 10025: 'feed11', 10026: 'feed12', 10027: 'feed13'}
COMPOSE = '/opt/neca-srt-relay/compose.yaml'


def command(*args, check=True):
    return subprocess.run(args, check=check, text=True, capture_output=True)


def active(unit):
    return command('systemctl', 'is-active', '--quiet', unit, check=False).returncode == 0


def enabled(unit):
    return command('systemctl', 'is-enabled', '--quiet', unit, check=False).returncode == 0


def feed_running(feed):
    result = command('docker', 'inspect', '--format', '{{.State.Running}}',
                     f'neca-srt-relay-{feed}-1', check=False)
    return result.returncode == 0 and result.stdout.strip() == 'true'


def listening(port):
    result = command('ss', '-H', '-lun')
    return any(line.split()[3].endswith(':' + str(port)) for line in result.stdout.splitlines())


def state(port):
    feed = FEEDS[port]
    plain = f'cliperquick-plain-srt@{port}.service'
    bridge = f'cliperquick-feed-bridge@{port}.service'
    plain_on, bridge_on = active(plain), active(bridge)
    feed_on, listening_on = feed_running(feed), listening(port)
    if plain_on and enabled(plain) and not bridge_on and not feed_on and listening_on:
        return 'plain'
    if bridge_on and enabled(bridge) and not plain_on and feed_on and listening_on:
        return 'streamid'
    if not plain_on and not bridge_on and not feed_on and not listening_on:
        return 'closed'
    return 'unknown'


def apply(port, target):
    feed = FEEDS[port]
    plain = f'cliperquick-plain-srt@{port}.service'
    bridge = f'cliperquick-feed-bridge@{port}.service'
    if target == 'closed':
        command('systemctl', 'disable', '--now', plain)
        command('systemctl', 'disable', '--now', bridge)
        command('docker', 'compose', '-f', COMPOSE, 'stop', feed)
    elif target == 'plain':
        command('systemctl', 'disable', '--now', bridge)
        command('docker', 'compose', '-f', COMPOSE, 'stop', feed)
        command('systemctl', 'enable', '--now', plain)
    else:
        command('systemctl', 'disable', '--now', plain)
        command('docker', 'compose', '-f', COMPOSE, 'up', '-d', feed)
        command('systemctl', 'enable', '--now', bridge)


def main():
    if len(sys.argv) == 2 and sys.argv[1] == 'list':
        for port in FEEDS:
            print(f'{port} {state(port)}')
        return
    if len(sys.argv) != 3 or not sys.argv[1].isdigit():
        raise SystemExit('Usage: cliper-srt-port-control list | <10020-10027> <plain|streamid|closed>')
    port, target = int(sys.argv[1]), sys.argv[2]
    if port not in FEEDS or target not in ('plain', 'streamid', 'closed'):
        raise SystemExit('Port or mode is not allowed')

    with open('/run/lock/cliper-srt-mode.lock', 'w') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX)
        previous = state(port)
        if previous == target:
            print(f'{port} {target}')
            return
        try:
            apply(port, target)
            for _ in range(20):
                if state(port) == target:
                    print(f'{port} {target}')
                    return
                time.sleep(0.25)
            raise RuntimeError('Requested state did not become ready')
        except Exception:
            if previous in ('plain', 'streamid', 'closed'):
                try:
                    apply(port, previous)
                except Exception:
                    print('Rollback failed', file=sys.stderr)
            raise


if __name__ == '__main__':
    main()
