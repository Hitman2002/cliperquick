"""Measure disposable local DVR exports; requires psutil and the generated 140 s fixture."""

import json
import subprocess
import sys
import time
from pathlib import Path

import psutil


def directory_bytes(directory: Path) -> int:
    if not directory.exists():
        return 0
    return sum(path.stat().st_size for path in directory.rglob("*") if path.is_file())


def measure(root: Path, seconds: int) -> dict:
    repo = Path(__file__).resolve().parents[1]
    output = root / f"benchmark-{seconds}.mp4"
    temp = repo / "storage" / "app" / "clip-exports"
    baseline = directory_bytes(temp)
    command = ["php", str(repo / "tests" / "benchmark_media_engine_export.php"),
               str(root / "original" / "index.m3u8"), "5", str(5 + seconds), "50", str(output)]
    start = time.perf_counter()
    process = subprocess.Popen(command, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)
    parent = psutil.Process(process.pid)
    peak_rss = 0
    peak_cpu_percent = 0.0
    peak_temp = 0
    max_cpu_seconds = 0.0
    last_cpu_seconds = None
    last_sample_time = None
    while process.poll() is None:
        try:
            family = [parent, *parent.children(recursive=True)]
            rss = 0
            cpu_seconds = 0.0
            for child in family:
                try:
                    rss += child.memory_info().rss
                    times = child.cpu_times()
                    cpu_seconds += times.user + times.system
                except psutil.Error:
                    continue
            peak_rss = max(peak_rss, rss)
            sampled_at = time.perf_counter()
            if last_cpu_seconds is not None and sampled_at > last_sample_time:
                peak_cpu_percent = max(peak_cpu_percent, max(0, cpu_seconds - last_cpu_seconds) / (sampled_at - last_sample_time) * 100)
            last_cpu_seconds = cpu_seconds
            last_sample_time = sampled_at
            max_cpu_seconds = max(max_cpu_seconds, cpu_seconds)
        except psutil.Error:
            pass
        peak_temp = max(peak_temp, directory_bytes(temp) - baseline)
        time.sleep(0.1)
    stdout, stderr = process.communicate()
    if process.returncode:
        raise RuntimeError(f"Export {seconds}s failed: {stderr[-2000:]}")
    wall_seconds = time.perf_counter() - start
    result = {
        "clip_seconds": seconds,
        "wall_seconds": round(wall_seconds, 3),
        "cpu_core_seconds": round(max_cpu_seconds, 3),
        "average_cpu_cores": round(max_cpu_seconds / wall_seconds, 2),
        "peak_cpu_percent_one_core_100": round(peak_cpu_percent, 1),
        "peak_rss_mib": round(peak_rss / 1048576, 2),
        "output_mib": round(output.stat().st_size / 1048576, 2),
        "peak_temporary_mib": round(peak_temp / 1048576, 2),
    }
    output.unlink()
    return result


def main() -> None:
    root = Path(sys.argv[1]).resolve()
    if not (root / "fixture.json").is_file():
        raise SystemExit("Expected a generated Media Engine fixture directory")
    measurements = [measure(root, seconds) for seconds in (10, 30, 60, 120)]
    print(json.dumps({"fixture": str(root), "measurements": measurements}, indent=2))


if __name__ == "__main__":
    main()
