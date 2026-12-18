#!/usr/bin/env python3
"""
Pemroses raster GeoTIFF Analisis Potensi Kekeringan:
- Klasifikasi Natural Breaks (Jenks) 3 kelas (Rendah, Sedang, Tinggi)
- Render PNG transparan ringan untuk overlay WebGIS (Leaflet ImageOverlay)
- Ekspor metadata bounds & legenda indeks ke JSON
"""

from __future__ import annotations

import argparse
import json
import os
from pathlib import Path
from typing import Any

import jenkspy
import numpy as np
from PIL import Image
import rasterio
from rasterio.warp import transform_bounds

# Hindari konflik PROJ_LIB / PROJ_DATA dari instalasi PostGIS/PostgreSQL di Windows
_rasterio_proj = Path(rasterio.__file__).resolve().parent / "proj_data"
if _rasterio_proj.exists():
    os.environ["PROJ_DATA"] = str(_rasterio_proj)
    os.environ["PROJ_LIB"] = str(_rasterio_proj)

CLASSES = [
    {"kelas": 1, "label": "Rendah", "warna": "#22c55e", "rgba": (34, 197, 94, 205)},
    {"kelas": 2, "label": "Sedang", "warna": "#f59e0b", "rgba": (245, 158, 11, 205)},
    {"kelas": 3, "label": "Tinggi", "warna": "#ef4444", "rgba": (239, 68, 68, 205)},
]


def compute_jenks_breaks(valid_values: np.ndarray, sample_size: int = 50000) -> list[float]:
    """Hitung batas kelas Natural Jenks (3 kelas -> 4 titik batas)."""
    total = valid_values.size
    if total == 0:
        raise ValueError("Raster tidak memiliki piksel valid.")

    sample = valid_values[:: max(1, total // sample_size)][:sample_size] if total > sample_size else valid_values
    breaks = jenkspy.jenks_breaks(sample.astype(np.float64).tolist(), n_classes=3)
    breaks[0] = float(valid_values.min())
    breaks[-1] = float(valid_values.max())
    return [float(b) for b in breaks]


def process_geotiff(
    input_path: Path,
    output_image_path: Path,
    output_json_path: Path,
    slug: str,
    name: str,
    year: int,
    max_dimension: int = 1600,
) -> dict[str, Any]:
    if not input_path.exists():
        raise FileNotFoundError(f"File GeoTIFF tidak ditemukan: {input_path}")

    with rasterio.open(input_path) as src:
        band = src.read(1).astype(np.float32)
        nodata = src.nodata
        crs_str = src.crs.to_string() if src.crs else "EPSG:4326"
        is_wgs84 = bool(src.crs and src.crs.is_geographic and ("WGS 84" in crs_str or "4326" in crs_str))

        if src.crs and not is_wgs84:
            west, south, east, north = transform_bounds(src.crs, "EPSG:4326", *src.bounds)
        else:
            west, south, east, north = (
                float(src.bounds.left),
                float(src.bounds.bottom),
                float(src.bounds.right),
                float(src.bounds.top),
            )
        orig_width, orig_height = int(src.width), int(src.height)

    valid_mask = np.isfinite(band)
    if nodata is not None and not np.isnan(nodata):
        valid_mask &= band != np.float32(nodata)

    valid_values = band[valid_mask]
    if valid_values.size == 0:
        raise ValueError("Semua piksel pada raster bernilai NoData / NaN.")

    b0, b1, b2, b3 = compute_jenks_breaks(valid_values)

    classified = np.zeros(band.shape, dtype=np.uint8)
    classified[valid_mask & (band <= b1)] = 1
    classified[valid_mask & (band > b1) & (band <= b2)] = 2
    classified[valid_mask & (band > b2)] = 3

    rgba = np.zeros((orig_height, orig_width, 4), dtype=np.uint8)
    legenda: list[dict[str, Any]] = []
    total_valid = int(valid_values.size)
    ranges = [(b0, b1), (b1, b2), (b2, b3)]

    for idx, cls in enumerate(CLASSES):
        mask_cls = classified == cls["kelas"]
        rgba[mask_cls] = cls["rgba"]
        c_min, c_max = ranges[idx]
        legenda.append(
            {
                "kelas": cls["kelas"],
                "label": cls["label"],
                "min": round(float(c_min), 4),
                "max": round(float(c_max), 4),
                "warna": cls["warna"],
                "persentase": round((int(np.count_nonzero(mask_cls)) / total_valid) * 100.0, 2),
            }
        )

    img = Image.fromarray(rgba, mode="RGBA")
    if max(orig_width, orig_height) > max_dimension:
        scale = max_dimension / float(max(orig_width, orig_height))
        img = img.resize(
            (max(1, int(round(orig_width * scale))), max(1, int(round(orig_height * scale)))),
            resample=Image.Resampling.NEAREST,
        )

    output_image_path.parent.mkdir(parents=True, exist_ok=True)
    img.quantize(colors=4, method=Image.Quantize.FASTOCTREE).save(output_image_path, format="PNG", optimize=True)

    metadata: dict[str, Any] = {
        "kode": slug,
        "nama_layer": name,
        "tahun": year,
        "metode_klasifikasi": "Natural Breaks (Jenks)",
        "bounds": [
            [round(south, 8), round(west, 8)],
            [round(north, 8), round(east, 8)],
        ],
        "image_filename": output_image_path.name,
        "legenda_kelas": legenda,
    }

    output_json_path.parent.mkdir(parents=True, exist_ok=True)
    output_json_path.write_text(json.dumps(metadata, indent=2, ensure_ascii=False), encoding="utf-8")
    return metadata


def main() -> None:
    parser = argparse.ArgumentParser(description="Proses GeoTIFF Potensi Kekeringan (Natural Jenks 3 Kelas)")
    parser.add_argument("--input", required=True)
    parser.add_argument("--output-image", required=True)
    parser.add_argument("--output-json", required=True)
    parser.add_argument("--slug", default="potensi-kekeringan-jember")
    parser.add_argument("--name", default="Analisis Potensi Kekeringan Kabupaten Jember")
    parser.add_argument("--year", type=int, default=2026)
    parser.add_argument("--max-size", type=int, default=1600)

    args = parser.parse_args()
    result = process_geotiff(
        input_path=Path(args.input),
        output_image_path=Path(args.output_image),
        output_json_path=Path(args.output_json),
        slug=args.slug,
        name=args.name,
        year=args.year,
        max_dimension=args.max_size,
    )
    print(json.dumps(result, indent=2, ensure_ascii=False))


if __name__ == "__main__":
    main()
