# -*- coding: utf-8 -*-
"""
Generator SQL import dataset proyek carbon offset CAMAR.

Sumber : CAMAR_Eligible_Supply_2021plus_harga.xlsx (sheet "Sheet1",
         193 proyek Gold Standard dengan harga terbuka dari Gold
         Standard Marketplace, disusun 26 November 2026).
Output : projects_dataset.sql (INSERT IGNORE, batch 100 baris/statement,
         aman di-import ulang karena project_code unik).

Cara pakai:
    python generate_projects_sql.py [path_xlsx]
"""

import sys
from pathlib import Path

import openpyxl

DEFAULT_XLSX = r"C:\Users\ASUS\Downloads\CAMAR_Eligible_Supply_2021plus_harga.xlsx"
SHEET_NAME = "Sheet1"
BATCH_SIZE = 100

# Label ramah untuk kode registry (kolom `standard` legacy).
REGISTRY_LABELS = {
    "GOLD": "Gold Standard",
    "VCS": "Verra VCS",
    "CAR": "Carbon Alliance (CAR)",
    "ACR": "ACR",
    "ISO": "ISO",
    "ART": "ART",
}


def sql_str(value):
    """Escape nilai string untuk MySQL (single-quoted)."""
    if value is None:
        return "NULL"
    text = str(value)
    text = text.replace("\r\n", " ").replace("\n", " ").replace("\t", " ")
    text = text.replace("\\", "\\\\").replace("'", "''").strip()
    if text == "":
        return "NULL"
    return "'" + text + "'"


def sql_num(value):
    """Escape nilai numerik; NULL bila kosong/non-numerik."""
    if value in (None, ""):
        return "NULL"
    try:
        number = float(value)
    except (TypeError, ValueError):
        return "NULL"
    if number.is_integer():
        return str(int(number))
    return repr(number)


def main():
    xlsx_path = sys.argv[1] if len(sys.argv) > 1 else DEFAULT_XLSX
    out_path = Path(__file__).parent / "projects_dataset.sql"

    wb = openpyxl.load_workbook(xlsx_path, read_only=True, data_only=True)
    ws = wb[SHEET_NAME]
    rows = ws.iter_rows(values_only=True)
    header = [
        (str(h).strip().replace("\n", " ") if h is not None else "col%d" % i)
        for i, h in enumerate(next(rows))
    ]
    data = list(rows)
    wb.close()

    def col(name):
        return header.index(name)

    C = {
        "project_code": col("Project ID"),
        "name": col("Project Name"),
        "registry": col("Voluntary Registry"),
        "registry_status": col("Voluntary Status"),
        "scope": col("Scope"),
        "type": col("Type"),
        "reduction_removal": col("Reduction / Removal"),
        "methodology": col("Methodology / Protocol"),
        "region": col("Region"),
        "country": col("Country"),
        "developer": col("Project Developer"),
        "credits_issued": col("Total Credits \nIssued".replace("\n", " ")),
        "credits_retired": col("Total Credits \nRetired".replace("\n", " ")),
        "credits_remaining": col("Total Credits Remaining"),
        "vintage_year": col("First Year of Project (Vintage)"),
        "annual": col("Estimated Annual Emission Reductions"),
        "certifications": col("Certifications"),
        "description": col("Project Description"),
        "eligible_supply": col("Eligible Supply 2021+ (tCO2e)"),
        "price_usd": col("Harga per ton (USD/tCO2e)"),
        "price_source": col("Sumber Harga"),
        "price_notes": col("Catatan Harga"),
    }

    values_columns = [
        "name", "company_name", "category", "location", "standard",
        "description", "methodology", "verification_status",
        "price_per_ton", "stock_available",
        "project_code", "registry", "registry_status", "project_type",
        "reduction_removal", "region", "country",
        "credits_issued", "credits_retired", "credits_remaining",
        "vintage_year", "estimated_annual_reductions", "certifications",
        "eligible_supply", "price_per_ton_usd", "price_source", "price_notes",
        "created_at", "updated_at",
    ]
    column_list = ", ".join(values_columns)

    statements = []
    seen_codes = set()
    skipped = 0

    for row in data:
        code = row[C["project_code"]]
        if code in (None, ""):
            skipped += 1
            continue
        code = str(code).strip()
        if code in seen_codes:
            skipped += 1
            continue
        seen_codes.add(code)

        registry = str(row[C["registry"]] or "").strip().upper()
        standard = REGISTRY_LABELS.get(registry, registry or None)

        values = [
            sql_str(row[C["name"]]),
            sql_str(row[C["developer"]]),
            sql_str(row[C["scope"]]),
            sql_str(row[C["country"]]),
            sql_str(standard),
            sql_str(row[C["description"]]),
            sql_str(row[C["methodology"]]),
            "'approved'",
            "NULL",
            "0",
            sql_str(code),
            sql_str(registry or None),
            sql_str(row[C["registry_status"]]),
            sql_str(row[C["type"]]),
            sql_str(row[C["reduction_removal"]]),
            sql_str(row[C["region"]]),
            sql_str(row[C["country"]]),
            sql_num(row[C["credits_issued"]]),
            sql_num(row[C["credits_retired"]]),
            sql_num(row[C["credits_remaining"]]),
            sql_num(row[C["vintage_year"]]),
            sql_num(row[C["annual"]]),
            sql_str(row[C["certifications"]]),
            sql_num(row[C["eligible_supply"]]),
            sql_num(row[C["price_usd"]]),
            sql_str(row[C["price_source"]]),
            sql_str(row[C["price_notes"]]),
            "CURRENT_TIMESTAMP",
            "CURRENT_TIMESTAMP",
        ]
        statements.append("(" + ", ".join(values) + ")")

    lines = []
    lines.append("-- ============================================================")
    lines.append("-- CAMAR - Import Dataset Proyek Carbon Offset")
    lines.append("-- Sumber : CAMAR_Eligible_Supply_2021plus_harga.xlsx")
    lines.append("-- Sheet  : %s (%d proyek Gold Standard, harga dari Gold" % (SHEET_NAME, len(statements)))
    lines.append("--          Standard Marketplace, disusun 26 November 2026)")
    lines.append("-- Kolom  : Project ID->project_code, Project Name->name,")
    lines.append("--          Project Developer->company_name, Scope->category,")
    lines.append("--          Country->location & country, Voluntary Registry->registry")
    lines.append("--          & standard (label ramah), Voluntary Status->registry_status,")
    lines.append("--          Type->project_type, Reduction/Removal, Methodology->methodology,")
    lines.append("--          Region, Total Credits Issued/Retired/Remaining,")
    lines.append("--          First Year Vintage->vintage_year,")
    lines.append("--          Estimated Annual Emission Reductions, Certifications,")
    lines.append("--          Project Description->description,")
    lines.append("--          Eligible Supply 2021+ (tCO2e)->eligible_supply,")
    lines.append("--          Harga per ton (USD)->price_per_ton_usd,")
    lines.append("--          Sumber/Catatan Harga->price_source/price_notes.")
    lines.append("--          Kolom harga legacy (IDR) dibiarkan NULL;")
    lines.append("--          stock_available=0 (belum dapat dibeli, hanya rekomendasi).")
    lines.append("-- Unik   : project_code (UNIQUE) + INSERT IGNORE -> import ulang aman.")
    lines.append("-- Catatan: dataset sudah melalui cleaning & seleksi eligible supply;")
    lines.append("--          verification_status di-set 'approved'.")
    lines.append("-- ============================================================")
    lines.append("SET NAMES utf8mb4;")
    lines.append("")

    for start in range(0, len(statements), BATCH_SIZE):
        chunk = statements[start:start + BATCH_SIZE]
        lines.append("INSERT IGNORE INTO projects (%s)" % column_list)
        lines.append("VALUES")
        lines.append(",\n".join(chunk) + ";")
        lines.append("")

    # Normalisasi proyek legacy (4 demo) agar ikut eligible dengan rule yang sama.
    lines.append("-- ------------------------------------------------------------")
    lines.append("-- Normalisasi proyek legacy (project_code IS NULL):")
    lines.append("-- 1) kategori lama dipetakan ke taksonomi dataset,")
    lines.append("-- 2) eligible_supply diisi dari stock_available,")
    lines.append("-- 3) country diisi 'Indonesia' (semua proyek legacy Indonesia).")
    lines.append("-- ------------------------------------------------------------")
    lines.append("UPDATE projects SET category = 'Forestry & Land Use'")
    lines.append("WHERE project_code IS NULL AND category IN ('Blue Carbon', 'Forestry & Nature-Based');")
    lines.append("")
    lines.append("UPDATE projects SET eligible_supply = stock_available, country = 'Indonesia'")
    lines.append("WHERE project_code IS NULL AND eligible_supply IS NULL AND stock_available > 0;")
    lines.append("")

    out_path.write_text("\n".join(lines), encoding="utf-8")
    print("wrote %s" % out_path)
    print("rows: %d | skipped (null/dup code): %d" % (len(statements), skipped))
    print("file size: %.2f MB" % (out_path.stat().st_size / 1024 / 1024))


if __name__ == "__main__":
    main()
