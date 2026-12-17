"""Generate a disposable, paired HLS fixture with a real PTS reset.

Usage: python tests/generate_media_engine_signal.py storage/app/media-engine-validation-001
The destination must be a new directory beneath storage/app.
"""

import argparse
import json
import os
import shutil
import subprocess
from datetime import datetime, timedelta, timezone
from pathlib import Path


def run(arguments: list[str]) -> None:
    result = subprocess.run(arguments, capture_output=True, text=True)
    if result.returncode:
        raise RuntimeError(result.stderr[-3000:])


def make_original(directory: Path, label: str, timecode: str, seconds: int) -> None:
    directory.mkdir(parents=True)
    font = "C\\\\:/Windows/Fonts/arial.ttf" if os.name == "nt" else "/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf"
    overlay = (
        f"drawtext=fontfile={font}:text={label}_FRAME_%{{n}}:x=18:y=18:fontsize=25:fontcolor=white:box=1:boxcolor=black@0.8,"
        f"drawtext=fontfile={font}:timecode={timecode.replace(':', chr(92) * 2 + ':')}:r=50:x=18:y=58:fontsize=25:fontcolor=yellow:box=1:boxcolor=black@0.8"
    )
    run([
        "ffmpeg", "-hide_banner", "-loglevel", "error",
        "-f", "lavfi", "-i", "testsrc2=size=640x360:rate=50",
        "-f", "lavfi", "-i", "sine=frequency=997:sample_rate=48000",
        "-f", "lavfi", "-i", "sine=frequency=503:sample_rate=48000",
        "-t", str(seconds), "-map", "0:v:0", "-map", "1:a:0", "-map", "2:a:0",
        "-vf", overlay, "-c:v", "libx264", "-preset", "veryfast", "-crf", "22",
        "-g", "100", "-keyint_min", "100", "-sc_threshold", "0",
        "-c:a", "aac", "-b:a", "128k", "-f", "hls", "-hls_time", "2",
        "-hls_list_size", "0", "-hls_flags", "independent_segments",
        "-hls_segment_filename", str(directory / "segment_%06d.ts"), "-y", str(directory / "index.m3u8"),
    ])


def make_proxy(original: Path, proxy: Path) -> None:
    proxy.mkdir(parents=True)
    run([
        "ffmpeg", "-hide_banner", "-loglevel", "error", "-i", str(original / "index.m3u8"),
        "-map", "0:v:0", "-map", "0:a:0", "-vf", "scale=320:180",
        "-c:v", "libx264", "-preset", "veryfast", "-crf", "28",
        "-g", "150", "-keyint_min", "150", "-sc_threshold", "0",
        "-c:a", "copy", "-f", "hls", "-hls_time", "3", "-hls_list_size", "0",
        "-hls_segment_filename", str(proxy / "segment_%06d.ts"), "-y", str(proxy / "index.m3u8"),
    ])


def entries(playlist: Path) -> list[tuple[float, Path]]:
    result = []
    duration = None
    for line in playlist.read_text(encoding="utf-8").splitlines():
        if line.startswith("#EXTINF:"):
            duration = float(line.split(":", 1)[1].split(",", 1)[0])
        elif line and not line.startswith("#"):
            if duration is None or not line.startswith("segment_") or not line.endswith(".ts"):
                raise ValueError("Unexpected fixture segment")
            result.append((duration, playlist.parent / line))
            duration = None
    return result


def combine(first: Path, second: Path, output: Path, anchor: datetime) -> dict:
    output.mkdir(parents=True)
    all_entries = [entries(first / "index.m3u8"), entries(second / "index.m3u8")]
    lines = ["#EXTM3U", "#EXT-X-VERSION:3", "#EXT-X-TARGETDURATION:3", "#EXT-X-MEDIA-SEQUENCE:0"]
    elapsed = 0.0
    index = 0
    reset_index = len(all_entries[0])
    for part, part_entries in enumerate(all_entries):
        if part:
            lines.append("#EXT-X-DISCONTINUITY")
        for duration, source in part_entries:
            name = f"segment_{index:06d}.ts"
            shutil.copyfile(source, output / name)
            lines.append(f"#EXTINF:{duration:.6f},")
            stamp = (anchor + timedelta(seconds=elapsed)).isoformat(timespec="milliseconds").replace("+00:00", "Z")
            lines.append(f"#EXT-X-PROGRAM-DATE-TIME:{stamp}")
            lines.append(name)
            elapsed += duration
            index += 1
    active = "\n".join(lines) + "\n"
    (output / "index.m3u8").write_text(active, encoding="utf-8")
    (output / "index-completed.m3u8").write_text(active + "#EXT-X-ENDLIST\n", encoding="utf-8")
    return {"segments": index, "reset_segment": reset_index, "playlist_duration_seconds": elapsed}


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument("destination", type=Path)
    parser.add_argument("--seconds-per-part", type=int, default=70)
    arguments = parser.parse_args()
    root = Path(__file__).resolve().parents[1]
    storage = (root / "storage" / "app").resolve()
    destination = arguments.destination.resolve()
    if storage not in destination.parents or destination.exists():
        raise SystemExit("Destination must be a new directory beneath storage/app")
    if arguments.seconds_per_part < 65 or arguments.seconds_per_part > 180:
        raise SystemExit("Each part must last 65–180 seconds")

    anchor = datetime(2026, 12, 17, 12, 0, tzinfo=timezone.utc)
    first_original = destination / "parts" / "a-original"
    second_original = destination / "parts" / "b-original"
    first_proxy = destination / "parts" / "a-proxy"
    second_proxy = destination / "parts" / "b-proxy"
    make_original(first_original, "A", "00:00:00:00", arguments.seconds_per_part)
    minutes, seconds = divmod(arguments.seconds_per_part, 60)
    make_original(second_original, "B", f"00:{minutes:02d}:{seconds:02d}:00", arguments.seconds_per_part)
    make_proxy(first_original, first_proxy)
    make_proxy(second_original, second_proxy)
    original = combine(first_original, second_original, destination / "original", anchor)
    proxy = combine(first_proxy, second_proxy, destination / "proxy", anchor)
    metadata = {"anchor_utc": anchor.isoformat(), "fps": "50/1", "original": original, "proxy": proxy}
    (destination / "fixture.json").write_text(json.dumps(metadata, indent=2), encoding="utf-8")
    print(json.dumps({"destination": str(destination), **metadata}))


if __name__ == "__main__":
    main()
