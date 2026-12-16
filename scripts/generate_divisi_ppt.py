#!/usr/bin/env python
# -*- coding: utf-8 -*-
"""
Generator presentasi KPI per divisi EPINDO (PPTX) dari data JSON.

Dipakai oleh App\\Services\\AdminAI\\DivisiPresentationService.
Usage: python generate_divisi_ppt.py <input.json> <output.pptx>
"""

import json
import math
import os
import sys

from pptx import Presentation
from pptx.chart.data import CategoryChartData
from pptx.dml.color import RGBColor
from pptx.enum.chart import XL_CHART_TYPE, XL_LABEL_POSITION, XL_LEGEND_POSITION
from pptx.enum.shapes import MSO_SHAPE
from pptx.enum.text import MSO_ANCHOR, PP_ALIGN
from pptx.util import Emu, Inches, Pt

# ---------------------------------------------------------------- palette
NAVY = RGBColor(0x1B, 0x2A, 0x4A)
NAVY_2 = RGBColor(0x24, 0x3B, 0x66)
TEAL = RGBColor(0x0E, 0x8F, 0x8F)
TEAL_DARK = RGBColor(0x0A, 0x6B, 0x6B)
CORAL = RGBColor(0xD9, 0x53, 0x4F)
GOLD = RGBColor(0xE0, 0xA0, 0x30)
GREEN = RGBColor(0x2E, 0x8B, 0x57)
LIGHT = RGBColor(0xF4, 0xF7, 0xFB)
BORDER = RGBColor(0xDD, 0xE3, 0xEC)
GRAY = RGBColor(0x5B, 0x67, 0x7A)
MUTED = RGBColor(0x8A, 0x95, 0xA6)
DARK = RGBColor(0x11, 0x18, 0x27)
WHITE = RGBColor(0xFF, 0xFF, 0xFF)
FONT = "Segoe UI"

SW = Inches(13.333)
SH = Inches(7.5)


# ---------------------------------------------------------------- helpers
def set_text(tf, text, size=14, bold=False, color=DARK, align=PP_ALIGN.LEFT,
             font=FONT, italic=False, spacing=1.0):
    tf.word_wrap = True
    p = tf.paragraphs[0]
    p.alignment = align
    p.line_spacing = spacing
    run = p.add_run()
    run.text = str(text)
    run.font.name = font
    run.font.size = Pt(size)
    run.font.bold = bold
    run.font.italic = italic
    run.font.color.rgb = color


def add_text(slide, x, y, w, h, text, size=14, bold=False, color=DARK,
             align=PP_ALIGN.LEFT, anchor=MSO_ANCHOR.TOP, italic=False,
             spacing=1.0, margin=0.0):
    box = slide.shapes.add_textbox(x, y, w, h)
    tf = box.text_frame
    tf.clear()
    tf.margin_left = Inches(margin)
    tf.margin_right = Inches(margin)
    tf.margin_top = Inches(0.02)
    tf.margin_bottom = Inches(0.02)
    tf.vertical_anchor = anchor
    set_text(tf, text, size=size, bold=bold, color=color, align=align,
             font=FONT, italic=italic, spacing=spacing)
    return box


def add_bullets(slide, x, y, w, h, items, size=12, color=DARK,
                bullet_color=TEAL, spacing=1.05, space_after=6):
    box = slide.shapes.add_textbox(x, y, w, h)
    tf = box.text_frame
    tf.clear()
    tf.word_wrap = True
    tf.margin_left = Inches(0.02)
    tf.margin_right = Inches(0.02)
    for i, item in enumerate(items):
        p = tf.paragraphs[0] if i == 0 else tf.add_paragraph()
        p.line_spacing = spacing
        p.space_after = Pt(space_after)

        b = p.add_run()
        b.text = "●  "
        b.font.name = FONT
        b.font.size = Pt(max(8, size - 2))
        b.font.color.rgb = bullet_color
        b.font.bold = True

        r = p.add_run()
        r.text = str(item)
        r.font.name = FONT
        r.font.size = Pt(size)
        r.font.color.rgb = color
    return box


def add_rect(slide, x, y, w, h, fill, line=None, shape=MSO_SHAPE.RECTANGLE,
             radius=None):
    shp = slide.shapes.add_shape(shape, x, y, w, h)
    shp.fill.solid()
    shp.fill.fore_color.rgb = fill
    if line is None:
        shp.line.fill.background()
    else:
        shp.line.color.rgb = line
        shp.line.width = Pt(0.9)
    if radius is not None and shape == MSO_SHAPE.ROUNDED_RECTANGLE:
        shp.adjustments[0] = radius
    if shp.has_text_frame:
        shp.text_frame.text = ""
    return shp


def status_color(achievement):
    if achievement >= 100:
        return GREEN
    if achievement >= 90:
        return GOLD
    return CORAL


def base_slide(prs, title, kicker=None, periode="", division=""):
    slide = prs.slides.add_slide(prs.slide_layouts[6])
    add_rect(slide, 0, 0, SW, Inches(0.10), NAVY)
    add_rect(slide, 0, Inches(0.10), Inches(1.25), Inches(0.05), TEAL)

    if kicker:
        add_text(slide, Inches(0.62), Inches(0.24), Inches(11.9), Inches(0.26),
                 kicker.upper(), size=9.5, bold=True, color=TEAL)
        title_y = Inches(0.48)
    else:
        title_y = Inches(0.34)

    add_text(slide, Inches(0.62), title_y, Inches(12.1), Inches(0.55),
             title, size=24, bold=True, color=NAVY)

    add_rect(slide, Inches(0.62), Inches(7.02), Inches(12.1), Emu(9525), BORDER)
    footer = f"PT ELEKTROPLATING SUPERINDO (EPINDO)  •  {division or 'Admin AI Agent'}  •  {periode}"
    add_text(slide, Inches(0.62), Inches(7.08), Inches(10.6), Inches(0.25),
             footer, size=8.5, color=MUTED)
    add_text(slide, Inches(11.9), Inches(7.08), Inches(0.85), Inches(0.25),
             f"{len(prs.slides):02d}", size=9, bold=True, color=NAVY,
             align=PP_ALIGN.RIGHT)
    return slide


def kpi_card(slide, x, y, w, h, label, value, note=None, color=TEAL):
    add_rect(slide, x, y, w, h, WHITE, line=BORDER,
             shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.08)
    add_rect(slide, x, y + Inches(0.12), Inches(0.07), h - Inches(0.24), color,
             shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.5)
    add_text(slide, x + Inches(0.18), y + Inches(0.13), w - Inches(0.25),
             Inches(0.26), label.upper(), size=9.5, bold=True, color=GRAY)
    add_text(slide, x + Inches(0.18), y + Inches(0.40), w - Inches(0.25),
             Inches(0.60), value, size=25, bold=True, color=NAVY)
    if note:
        add_text(slide, x + Inches(0.18), y + h - Inches(0.38), w - Inches(0.25),
                 Inches(0.28), note, size=8.8, color=MUTED)


def fmt_pct(value, decimals=1):
    text = f"{float(value):.{decimals}f}"
    return text.replace(".", ",") + "%"


def fmt_num(value, unit=""):
    if value is None:
        return "-"
    try:
        v = float(value)
    except (TypeError, ValueError):
        return str(value)
    if abs(v - round(v)) < 1e-9:
        text = f"{int(round(v)):,}".replace(",", ".")
    elif abs(v) < 10:
        text = f"{v:.2f}".replace(".", ",")
    else:
        text = f"{v:,.1f}".replace(",", "X").replace(".", ",").replace("X", ".")
    unit = (unit or "").strip()
    if unit == "%":
        return text + "%"
    return (text + " " + unit).strip() if unit else text


def style_chart(chart, legend=True, font_size=9, number_format="0"):
    chart.font.name = FONT
    chart.font.size = Pt(font_size)
    chart.font.color.rgb = GRAY
    chart.has_legend = legend
    if legend:
        chart.legend.position = XL_LEGEND_POSITION.BOTTOM
        chart.legend.include_in_layout = False
        chart.legend.font.size = Pt(9.5)
        chart.legend.font.color.rgb = GRAY

    va = chart.value_axis
    va.has_major_gridlines = True
    va.major_gridlines.format.line.color.rgb = RGBColor(0xE8, 0xEC, 0xF2)
    va.major_gridlines.format.line.width = Pt(0.75)
    va.tick_labels.font.size = Pt(9)
    va.tick_labels.font.color.rgb = MUTED

    ca = chart.category_axis
    ca.tick_labels.font.size = Pt(10)
    ca.tick_labels.font.color.rgb = DARK
    ca.format.line.color.rgb = BORDER

    plot = chart.plots[0]
    plot.has_data_labels = True
    dl = plot.data_labels
    dl.font.size = Pt(9)
    dl.font.bold = True
    dl.font.color.rgb = NAVY
    dl.number_format = number_format
    dl.number_format_is_linked = False
    try:
        dl.position = XL_LABEL_POSITION.OUTSIDE_END
    except Exception:
        pass


# ---------------------------------------------------------------- slides
def slide_cover(prs, data):
    div = data["division"]
    slide = prs.slides.add_slide(prs.slide_layouts[6])
    add_rect(slide, 0, 0, SW, SH, NAVY)
    add_rect(slide, Inches(10.4), Inches(-1.2), Inches(5.2), Inches(5.2), NAVY_2,
             shape=MSO_SHAPE.OVAL)
    add_rect(slide, Inches(11.6), Inches(3.4), Inches(3.6), Inches(3.6), TEAL,
             shape=MSO_SHAPE.OVAL)
    add_rect(slide, Inches(-1.2), Inches(5.9), Inches(4.4), Inches(4.4), NAVY_2,
             shape=MSO_SHAPE.OVAL)

    add_text(slide, Inches(0.9), Inches(0.9), Inches(9.8), Inches(0.3),
             "LAPORAN KINERJA DIVISI  •  " + data["periode"].upper(),
             size=11, bold=True, color=RGBColor(0x8F, 0xD4, 0xD4))

    add_text(slide, Inches(0.9), Inches(1.5), Inches(10.9), Inches(1.9),
             div["name"], size=40, bold=True, color=WHITE, spacing=0.95)

    add_text(slide, Inches(0.9), Inches(3.05), Inches(10.6), Inches(0.55),
             data.get("summary_line", ""), size=16,
             color=RGBColor(0xD6, 0xDE, 0xEC))

    chips = [
        ("SKOR KPI", fmt_pct(data['score'])),
        ("KPI TERCAPAI", f"{data['achieved']}/{data['kpi_total']}"),
        ("PERLU PERHATIAN", f"{data['warning'] + data['below']}"),
    ]
    x = Inches(0.9)
    for label, value in chips:
        add_rect(slide, x, Inches(4.0), Inches(2.85), Inches(1.05),
                 RGBColor(0x2A, 0x3D, 0x66), line=RGBColor(0x3C, 0x55, 0x86),
                 shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.12)
        add_text(slide, x + Inches(0.22), Inches(4.12), Inches(2.5), Inches(0.24),
                 label, size=9, bold=True, color=RGBColor(0x8F, 0xD4, 0xD4))
        add_text(slide, x + Inches(0.22), Inches(4.36), Inches(2.5), Inches(0.5),
                 value, size=22, bold=True, color=WHITE)
        x += Inches(3.05)

    add_text(slide, Inches(0.9), Inches(5.55), Inches(11.0), Inches(0.3),
             "Kepala Divisi: " + div["head"], size=12, bold=True, color=WHITE)
    add_text(slide, Inches(0.9), Inches(5.88), Inches(11.0), Inches(0.3),
             f"PT ELEKTROPLATING SUPERINDO (EPINDO)  •  Disusun otomatis oleh Admin AI Agent  •  {data['generated']}",
             size=9.5, color=RGBColor(0xA9, 0xB6, 0xCC))
    add_text(slide, Inches(0.9), Inches(6.2), Inches(11.0), Inches(0.3),
             "Data internal — verifikasi sebelum dipublikasikan.",
             size=8.5, italic=True, color=RGBColor(0x8F, 0x9C, 0xB3))
    return slide


def slide_summary(prs, data, periode, division):
    slide = base_slide(prs, "Ringkasan Eksekutif", "SOROTAN KINERJA", periode, division)
    score = data["score"]
    color = status_color(score)

    cards = [
        ("SKOR KPI DIVISI", fmt_pct(score), "Rata-rata berbobot", color),
        ("KPI TERCAPAI", f"{data['achieved']}/{data['kpi_total']}", "≥ 100% target", GREEN),
        ("PERLU PERHATIAN", str(data["warning"] + data["below"]), "Di bawah 100% target", GOLD),
        ("DEPARTEMEN", str(len(data["departments"])), "Unit dalam divisi", TEAL),
    ]
    x = Inches(0.62)
    for label, value, note, col in cards:
        kpi_card(slide, x, Inches(1.25), Inches(2.92), Inches(1.5),
                 label, value, note, col)
        x += Inches(3.06)

    add_rect(slide, Inches(0.62), Inches(2.98), Inches(5.93), Inches(3.85), LIGHT,
             shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.05)
    add_text(slide, Inches(0.85), Inches(3.14), Inches(5.5), Inches(0.3),
             "KPI UNGGULAN", size=10, bold=True, color=GREEN)
    add_bullets(slide, Inches(0.85), Inches(3.47), Inches(5.45), Inches(3.1),
                data["highlights"][:4], size=10.5, bullet_color=GREEN, space_after=5)

    add_rect(slide, Inches(6.79), Inches(2.98), Inches(5.93), Inches(3.85), LIGHT,
             shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.05)
    add_text(slide, Inches(7.02), Inches(3.14), Inches(5.5), Inches(0.3),
             "PERLU PERHATIAN", size=10, bold=True, color=CORAL)
    add_bullets(slide, Inches(7.02), Inches(3.47), Inches(5.45), Inches(3.1),
                data["gaps"][:4], size=10.5, bullet_color=CORAL, space_after=5)
    return slide


def slide_dept_score(prs, data, periode, division):
    slide = base_slide(prs, "Skor KPI per Departemen", "DEPARTEMEN", periode, division)
    depts = data["departments"]

    add_text(slide, Inches(0.62), Inches(1.16), Inches(8.3), Inches(0.3),
             "Skor berbobot 0–120% (di-cap 120%)", size=10.5, italic=True, color=GRAY)

    cd = CategoryChartData()
    cd.categories = [d["code"] for d in depts]
    cd.add_series("Skor KPI", [round(d["score"], 1) for d in depts])
    cd.add_series("Target", [100 for _ in depts])

    gf = slide.shapes.add_chart(XL_CHART_TYPE.COLUMN_CLUSTERED,
                                Inches(0.62), Inches(1.5), Inches(8.3), Inches(5.1), cd)
    chart = gf.chart
    style_chart(chart, legend=True, number_format='0"%"')
    chart.value_axis.minimum_scale = 0
    chart.value_axis.maximum_scale = 120
    chart.plots[0].gap_width = 60
    chart.plots[0].overlap = -10
    chart.series[0].format.fill.solid()
    chart.series[0].format.fill.fore_color.rgb = TEAL
    chart.series[1].format.fill.solid()
    chart.series[1].format.fill.fore_color.rgb = RGBColor(0xC9, 0xD3, 0xE0)

    add_rect(slide, Inches(9.12), Inches(1.5), Inches(3.6), Inches(5.1), LIGHT,
             shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.05)
    add_text(slide, Inches(9.32), Inches(1.66), Inches(3.2), Inches(0.3),
             "RINCIAN DEPARTEMEN", size=10, bold=True, color=TEAL)

    y = Inches(2.0)
    for d in depts:
        col = status_color(d["score"])
        add_text(slide, Inches(9.32), y, Inches(0.62), Inches(0.24),
                 d["code"], size=10, bold=True, color=NAVY)
        add_text(slide, Inches(9.95), y, Inches(1.55), Inches(0.24),
                 d["name"][:26], size=8.5, color=GRAY)
        add_text(slide, Inches(11.55), y, Inches(0.95), Inches(0.24),
                 fmt_pct(d['score']), size=11, bold=True, color=col,
                 align=PP_ALIGN.RIGHT)
        add_text(slide, Inches(9.32), y + Inches(0.22), Inches(3.2), Inches(0.2),
                 f"{d['achieved']}/{d['kpi_count']} KPI tercapai", size=8, color=MUTED)
        y += Inches(0.62)
    return slide


def slide_kpi_table(prs, data, periode, division, rows, part, total_parts):
    title = "Peta KPI Divisi"
    if total_parts > 1:
        title += f" (Bagian {part}/{total_parts})"
    slide = base_slide(prs, title, "DETAIL KPI", periode, division)

    headers = ["KPI", "Departemen", "Aktual", "Target", "Capaian", "Status"]
    widths = [4.75, 1.75, 1.35, 1.35, 1.05, 1.65]
    total_w = sum(widths)

    x0 = Inches(0.62)
    y0 = Inches(1.28)
    row_h = Inches(0.38)

    table_shape = slide.shapes.add_table(len(rows) + 1, len(headers),
                                         x0, y0, Inches(12.1),
                                         row_h * (len(rows) + 1))
    table = table_shape.table
    for i, cw in enumerate(widths):
        table.columns[i].width = Emu(int(Inches(12.1) * cw / total_w))

    for c_idx, head in enumerate(headers):
        cell = table.cell(0, c_idx)
        cell.fill.solid()
        cell.fill.fore_color.rgb = NAVY
        cell.margin_left = Inches(0.06)
        cell.margin_right = Inches(0.05)
        cell.margin_top = Inches(0.01)
        cell.margin_bottom = Inches(0.01)
        cell.vertical_anchor = MSO_ANCHOR.MIDDLE
        tf = cell.text_frame
        tf.clear()
        p = tf.paragraphs[0]
        run = p.add_run()
        run.text = head
        run.font.name = FONT
        run.font.size = Pt(8.8)
        run.font.bold = True
        run.font.color.rgb = WHITE

    for r_idx, k in enumerate(rows, start=1):
        bg = WHITE if r_idx % 2 == 1 else LIGHT
        values = [
            k["code"] + "  " + k["name"],
            k["dept_code"],
            fmt_num(k["actual"], k["unit"]),
            fmt_num(k["target"], k["unit"]),
            fmt_pct(k['achievement']),
            k["status"],
        ]
        for c_idx, val in enumerate(values):
            cell = table.cell(r_idx, c_idx)
            cell.fill.solid()
            cell.fill.fore_color.rgb = bg
            cell.margin_left = Inches(0.06)
            cell.margin_right = Inches(0.05)
            cell.margin_top = Inches(0.01)
            cell.margin_bottom = Inches(0.01)
            cell.vertical_anchor = MSO_ANCHOR.MIDDLE
            tf = cell.text_frame
            tf.clear()
            p = tf.paragraphs[0]
            run = p.add_run()
            run.text = str(val)
            run.font.name = FONT
            run.font.size = Pt(8.4)
            run.font.bold = c_idx in (0, 4, 5)
            run.font.color.rgb = DARK
            if c_idx == 4:
                run.font.color.rgb = status_color(k["achievement"])
            if c_idx == 5:
                run.font.color.rgb = status_color(k["achievement"])
            if c_idx in (2, 3, 4):
                p.alignment = PP_ALIGN.RIGHT
    return slide


def slide_actions(prs, data, periode, division):
    slide = base_slide(prs, "Rencana Tindak Lanjut", "AKSI 30 HARI", periode, division)

    headers = ["#", "Aksi Perbaikan", "PIC", "Target"]
    widths = [0.5, 7.2, 2.3, 1.6]
    actions = data.get("actions", [])[:6]
    total_w = sum(widths)

    table_shape = slide.shapes.add_table(len(actions) + 1, len(headers),
                                         Inches(0.62), Inches(1.3), Inches(12.1),
                                         Inches(0.46) * (len(actions) + 1))
    table = table_shape.table
    for i, cw in enumerate(widths):
        table.columns[i].width = Emu(int(Inches(12.1) * cw / total_w))

    for c_idx, head in enumerate(headers):
        cell = table.cell(0, c_idx)
        cell.fill.solid()
        cell.fill.fore_color.rgb = NAVY
        cell.margin_left = Inches(0.08)
        cell.vertical_anchor = MSO_ANCHOR.MIDDLE
        tf = cell.text_frame
        tf.clear()
        p = tf.paragraphs[0]
        run = p.add_run()
        run.text = head
        run.font.name = FONT
        run.font.size = Pt(10)
        run.font.bold = True
        run.font.color.rgb = WHITE

    for r_idx, a in enumerate(actions, start=1):
        values = [a.get("prioritas", r_idx), a.get("aksi", ""), a.get("pic", ""), a.get("target", "")]
        for c_idx, val in enumerate(values):
            cell = table.cell(r_idx, c_idx)
            cell.fill.solid()
            cell.fill.fore_color.rgb = WHITE if r_idx % 2 == 1 else LIGHT
            cell.margin_left = Inches(0.08)
            cell.margin_right = Inches(0.06)
            cell.margin_top = Inches(0.02)
            cell.margin_bottom = Inches(0.02)
            cell.vertical_anchor = MSO_ANCHOR.MIDDLE
            tf = cell.text_frame
            tf.clear()
            p = tf.paragraphs[0]
            run = p.add_run()
            run.text = str(val)
            run.font.name = FONT
            run.font.size = Pt(9.6)
            run.font.color.rgb = DARK
            run.font.bold = c_idx == 0
            if c_idx == 0:
                p.alignment = PP_ALIGN.CENTER

    add_rect(slide, Inches(0.62), Inches(6.05), Inches(12.1), Inches(0.72), NAVY,
             shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.1)
    add_text(slide, Inches(0.85), Inches(6.16), Inches(8.4), Inches(0.45),
             "Fokus eksekusi 30 hari pertama — review progres tiap pekan.",
             size=13, bold=True, color=WHITE)
    add_text(slide, Inches(9.2), Inches(6.22), Inches(3.3), Inches(0.35),
             "Kadiv: " + data["division"]["head"], size=9.5,
             color=RGBColor(0xB8, 0xC6, 0xDC), align=PP_ALIGN.RIGHT)
    return slide


def slide_closing(prs, data, periode, division):
    slide = base_slide(prs, "Fokus 30 Hari ke Depan", "PENUTUP", periode, division)
    score = data["score"]
    col = status_color(score)

    add_rect(slide, Inches(0.62), Inches(1.35), Inches(5.4), Inches(4.9), NAVY,
             shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.05)
    add_text(slide, Inches(0.95), Inches(1.62), Inches(4.8), Inches(0.3),
             "SKOR KPI DIVISI", size=10, bold=True, color=RGBColor(0x8F, 0xD4, 0xD4))
    add_text(slide, Inches(0.95), Inches(1.98), Inches(4.8), Inches(1.3),
             fmt_pct(score), size=60, bold=True, color=WHITE)
    add_text(slide, Inches(0.95), Inches(3.35), Inches(4.8), Inches(1.3),
             data.get("summary_line", ""), size=13,
             color=RGBColor(0xD6, 0xDE, 0xEC))
    add_text(slide, Inches(0.95), Inches(4.75), Inches(4.8), Inches(0.9),
             "Terima kasih — fokus pada eksekusi, bukan hanya angka.",
             size=12, bold=True, color=RGBColor(0x8F, 0xD4, 0xD4))

    add_text(slide, Inches(6.4), Inches(1.45), Inches(6.2), Inches(0.3),
             "PRIORITAS PERBAIKAN", size=10, bold=True, color=CORAL)
    add_bullets(slide, Inches(6.4), Inches(1.8), Inches(6.2), Inches(4.4),
                data["gaps"][:5], size=11, bullet_color=CORAL, space_after=7)
    return slide


# ---------------------------------------------------------------- main
def main():
    if len(sys.argv) < 3:
        print("Usage: python generate_divisi_ppt.py <input.json> <output.pptx>")
        return 1

    input_path, output_path = sys.argv[1], sys.argv[2]
    with open(input_path, "r", encoding="utf-8") as fh:
        data = json.load(fh)

    prs = Presentation()
    prs.slide_width = SW
    prs.slide_height = SH
    periode = data.get("periode", "")
    division = data.get("division", {}).get("name", "")

    slide_cover(prs, data)
    slide_summary(prs, data, periode, division)
    slide_dept_score(prs, data, periode, division)

    per_slide = 12
    kpis = data.get("kpis", [])
    total_parts = max(1, math.ceil(len(kpis) / per_slide))
    for part in range(total_parts):
        rows = kpis[part * per_slide:(part + 1) * per_slide]
        slide_kpi_table(prs, data, periode, division, rows, part + 1, total_parts)

    slide_actions(prs, data, periode, division)
    slide_closing(prs, data, periode, division)

    os.makedirs(os.path.dirname(output_path), exist_ok=True)
    prs.save(output_path)
    print(f"OK: {output_path}")
    return 0


if __name__ == "__main__":
    sys.exit(main())

