"""Validate the delivered legacy Clipper-2C frame maps against both videos.

Usage: python tests/validate_clipper_2c.py C:/path/to/test
Requires ffmpeg and ffprobe on PATH. Reads the delivered files without modifying them.
"""

import hashlib
import json
import subprocess
import sys
import tempfile
import zipfile
from collections import defaultdict
from datetime import datetime, timedelta
from fractions import Fraction
from pathlib import Path, PurePosixPath


def require(condition: bool, message: str) -> None:
    if not condition:
        raise AssertionError(message)


def sha256(data: bytes) -> str:
    return hashlib.sha256(data).hexdigest()


def command(*args: str) -> bytes:
    process = subprocess.run(args, capture_output=True)
    if process.returncode:
        raise RuntimeError(f"{' '.join(args[:3])}: {process.stderr.decode(errors='replace')[-1200:]}")
    return process.stdout


def probe(path: Path, select: str, entries: str) -> dict:
    return json.loads(command("ffprobe", "-v", "error", "-select_streams", select,
                              "-show_entries", entries, "-of", "json", str(path)))


def video_frames(path: Path) -> list[tuple[int, int, bool]]:
    timestamps = probe(path, "v:0", "frame=best_effort_timestamp,key_frame")["frames"]
    strip = command("ffmpeg", "-v", "error", "-i", str(path), "-map", "0:v:0",
                    "-vf", "crop=iw/2:2:0:20,scale=10:1:flags=area,format=gray",
                    "-f", "rawvideo", "-")
    require(len(strip) == 10 * len(timestamps), f"Frame strip count differs: {path}")
    result = []
    for position, frame in enumerate(timestamps):
        bits = strip[position * 10:(position + 1) * 10]
        number = int("".join("1" if value > 128 else "0" for value in bits), 2)
        result.append((int(frame["best_effort_timestamp"]), number, bool(frame["key_frame"])))
    return result


def audio_packet_pts(path: Path, stream: int) -> list[int]:
    packets = probe(path, f"a:{stream}", "packet=pts")["packets"]
    return [int(packet["pts"]) for packet in packets]


def utc(anchor: str, elapsed_us: int, original_reference: int, pts: int) -> datetime:
    microseconds = elapsed_us + round(Fraction((pts - original_reference) * 100, 9))
    return datetime.fromisoformat(anchor) + timedelta(microseconds=microseconds)


def main(folder: Path) -> dict:
    archive = folder / "Clipper-2C.zip"
    extracted = folder / "Clipper-2C"
    fixtures = json.loads((folder / "DVR-2C-fixtures.json").read_text(encoding="utf-8"))
    checksums = dict(line.split(None, 1)[::-1] for line in
                     (folder / "SHA256SUMS.txt").read_text(encoding="utf-8").splitlines())
    for filename, expected in checksums.items():
        require(sha256((folder / filename).read_bytes()) == expected, f"Package checksum: {filename}")

    with zipfile.ZipFile(archive) as package:
        require(package.testzip() is None, "ZIP CRC failed")
        for entry in package.infolist():
            relative = PurePosixPath(entry.filename)
            require(not relative.is_absolute() and ".." not in relative.parts, "Unsafe ZIP entry")
            if entry.is_dir():
                continue
            file = extracted.joinpath(*relative.parts)
            require(file.is_file(), f"Missing extracted file: {relative}")
            require(sha256(file.read_bytes()) == sha256(package.read(entry)),
                    f"Extracted file differs from ZIP: {relative}")

        maps_by_epoch = defaultdict(list)
        all_proxy_frames = 0
        for item in fixtures["segments"]:
            key = item["key"]
            require(len(key) == 4 and key[:2] == ["match", "proxy"], f"Invalid key: {key}")
            ts = item["ts"]
            map_path = item["map_path"]
            data = json.loads(package.read(map_path))
            frames = data["frames"]
            require([data["session"], data["source"], data["discontinuity"], data["sequence"]] == key,
                    f"Key mismatch: {map_path}")
            require(data["closed"] is True, f"Unclosed segment: {ts}")
            require(len(frames) == item["frames"] and frames, f"Map count: {map_path}")
            require(sha256(package.read(map_path)) == item["map_file_sha256"], f"Map hash: {map_path}")
            require(len(package.read(ts)) == item["ts_bytes"] and
                    sha256(package.read(ts)) == item["ts_sha256"], f"TS bytes/hash: {ts}")
            require(frames[0] == item["first"] and frames[-1] == item["last"], f"Map bounds: {map_path}")
            require(data["original_ticks"] == item["original_ticks"] and
                    data["proxy_ticks"] == item["proxy_ticks"], f"PTS bounds: {map_path}")
            require(data["program_date_time"] == item["program_date_time"] and
                    data["utc_end"] == item["utc_end"], f"UTC bounds: {map_path}")
            require(data["mux_offset_ticks"] == frames[0][2] - frames[0][1], f"Mux offset: {map_path}")
            fps = Fraction(data["fps"])
            require(fps > 0 and data["frame_step"] in (1, 2), f"Frame rate/step: {map_path}")
            require(all(frames[i][0] - frames[i - 1][0] == data["frame_step"] and
                        frames[i][1] > frames[i - 1][1] and frames[i][2] > frames[i - 1][2] and
                        frames[i][2] - frames[i][1] == data["mux_offset_ticks"]
                        for i in range(1, len(frames))), f"Frame order/offset: {map_path}")
            require(utc(data["utc_anchor"], data["elapsed_us"], data["original_pts"], frames[0][1]) ==
                    datetime.fromisoformat(data["program_date_time"]), f"PDT mapping: {map_path}")
            actual = video_frames(extracted / ts)
            require([(pts, number) for pts, number, _ in actual] ==
                    [(frame[2], frame[0]) for frame in frames], f"Decoded proxy frame/PTS mismatch: {ts}")
            require(actual[0][2], f"Segment does not start with a keyframe: {ts}")
            maps_by_epoch[key[2]].append((key[3], data))
            all_proxy_frames += len(frames)

        require(len(fixtures["segments"]) == 14 and all_proxy_frames == 1065,
                "Expected 14 segments and 1065 mapped proxy frames")
        require(sorted(maps_by_epoch) == list(range(5)), "Expected epochs 0–4")

        original_checked = 0
        audio_packets_checked = 0
        epoch_summary = []
        epoch_ranges = []
        for epoch, sequences in sorted(maps_by_epoch.items()):
            sequences.sort()
            require([sequence for sequence, _ in sequences] == list(range(len(sequences))),
                    f"Sequence gap: epoch {epoch}")
            expected = [frame for _, data in sequences for frame in data["frames"]]
            original = video_frames(extracted / f"original-{epoch}.ts")
            original_by_pts = {pts: number for pts, number, _ in original}
            require(len(original_by_pts) == len(original), f"Duplicate original PTS: epoch {epoch}")
            for index, original_pts, _ in expected:
                require(original_by_pts.get(original_pts) == index,
                        f"Original frame/PTS mismatch: epoch {epoch}, frame {index}")
                original_checked += 1
            for (_, left), (_, right) in zip(sequences, sequences[1:]):
                require(left["frames"][-1][0] + left["frame_step"] == right["frames"][0][0],
                        f"Frame gap at segment boundary: epoch {epoch}")
                require(abs(left["proxy_ticks"][1] - right["proxy_ticks"][0]) <= 2,
                        f"PTS boundary gap: epoch {epoch}")
            result = json.loads(package.read(f"result-{epoch}.json"))
            require(sha256(package.read(f"original-{epoch}.ts")) == result["sha256"],
                    f"Original source hash: epoch {epoch}")
            require(result["frames"] == len(expected) and result["max_error"] == 0,
                    f"Result metadata: epoch {epoch}")
            for audio_stream in (0, 1):
                source_pts = audio_packet_pts(extracted / f"original-{epoch}.ts", audio_stream)
                proxy_pts = [pts for sequence, _ in sequences for pts in
                             audio_packet_pts(extracted / f"match/{epoch}/{sequence:09d}.ts", audio_stream)]
                require(source_pts == proxy_pts, f"Audio {audio_stream} PTS mismatch: epoch {epoch}")
                audio_packets_checked += len(proxy_pts)
            epoch_ranges.append((datetime.fromisoformat(sequences[0][1]["program_date_time"]),
                                 datetime.fromisoformat(sequences[-1][1]["utc_end"])))
            epoch_summary.append({"epoch": epoch, "fps": sequences[0][1]["fps"],
                                  "step": sequences[0][1]["frame_step"], "mapped": len(expected),
                                  "original_decoded": len(original)})

        gaps = [(right[0] - left[1]).total_seconds()
                for left, right in zip(epoch_ranges, epoch_ranges[1:])]
        require(all(gap > 0 for gap in gaps), "Epoch gap was silently filled")
        half_mapped = {frame[0] for _, data in maps_by_epoch[4] for frame in data["frames"]}
        require(half_mapped == set(range(0, 150, 2)), "Half-rate source frames were inferred")

        for lookup in fixtures["lookup_tests"]:
            key = lookup["key"]
            data = dict(maps_by_epoch[key[2]])[key[3]]
            found = [frame for frame in data["frames"] if frame[2] == lookup["proxy_pts"]]
            require(len(found) == 1 and found[0][:2] ==
                    [lookup["expected_input_frame"], lookup["expected_original_pts"]],
                    f"Lookup mismatch: {key}, PTS {lookup['proxy_pts']}")

        with tempfile.TemporaryDirectory(prefix="clipper-2c-") as temporary:
            output = Path(temporary) / "original-clip.mp4"
            filters = (
                "[0:v:0]trim=start_frame=30:end_frame=120,setpts=PTS-STARTPTS[v];"
                "[0:a:0]atrim=start=1.2:end=4.8,asetpts=PTS-STARTPTS[a0];"
                "[0:a:1]atrim=start=1.2:end=4.8,asetpts=PTS-STARTPTS[a1]"
            )
            command("ffmpeg", "-v", "error", "-i", str(extracted / "original-0.ts"),
                    "-filter_complex", filters, "-map", "[v]", "-map", "[a0]", "-map", "[a1]",
                    "-c:v", "libx264", "-preset", "veryfast", "-crf", "18", "-c:a", "aac",
                    "-b:a", "128k", str(output))
            clipped = video_frames(output)
            require([number for _, number, _ in clipped] == list(range(30, 120)),
                    "Original export IN/OUT frame mismatch")
            streams = json.loads(command("ffprobe", "-v", "error", "-show_streams", "-of", "json", str(output)))["streams"]
            require(sum(stream["codec_type"] == "audio" for stream in streams) == 2,
                    "Original export lost an audio track")

    return {"archive_sha256": checksums["Clipper-2C.zip"], "segments": len(fixtures["segments"]),
            "mapped_proxy_frames": all_proxy_frames, "verified_original_correspondences": original_checked,
            "audio_packet_pts_matches": audio_packets_checked, "lookups": len(fixtures["lookup_tests"]),
            "original_export_first_last": [clipped[0][1], clipped[-1][1]],
            "original_export_audio_tracks": 2, "epoch_gaps_seconds": gaps,
            "half_rate_unmapped_original_frames": 75, "epochs": epoch_summary}


if __name__ == "__main__":
    print(json.dumps(main(Path(sys.argv[1]).resolve()), indent=2))
