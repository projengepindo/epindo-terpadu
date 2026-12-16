#!/usr/bin/env python
# -*- coding: utf-8 -*-
"""
Generator presentasi produksi EPINDO (PPTX) dari data JSON.

Dipakai oleh App\\Services\\AdminAI\\ProduksiPresentationService.
Usage: python generate_produksi_ppt.py <input.json> <output.pptx>
"""

import json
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
LIGHT_2 = RGBColor(0xEA, 0xF2, 0xF2)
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
             align=PP_ALIGN.LEFT, font=FONT, anchor=MSO_ANCHOR.TOP,
             italic=False, spacing=1.0, margin=0.0):
    box = slide.shapes.add_textbox(x, y, w, h)
    tf = box.text_frame
    tf.clear()
    tf.margin_left = Inches(margin)
    tf.margin_right = Inches(margin)
    tf.margin_top = Inches(0.02)
    tf.margin_bottom = Inches(0.02)
    tf.vertical_anchor = anchor
    set_text(tf, text, size=size, bold=bold, color=color, align=align,
             font=font, italic=italic, spacing=spacing)
    return box


def add_bullets(slide, x, y, w, h, items, size=14, color=DARK,
                bullet_color=TEAL, spacing=1.05, space_after=7):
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


def status_of(actual, target, polarity="max"):
    try:
        actual = float(actual)
        target = float(target)
    except (TypeError, ValueError):
        return "info", MUTED
    if target == 0:
        return "info", TEAL
    if polarity == "min":
        if actual <= target:
            return "good", GREEN
        if actual <= target * 1.05:
            return "warn", GOLD
        return "bad", CORAL
    if actual >= target:
        return "good", GREEN
    if actual >= target * 0.95:
        return "warn", GOLD
    return "bad", CORAL


def kpi_card(slide, x, y, w, h, label, value, target, unit="%", polarity="max",
             note=None):
    # value bisa berupa angka atau string terformat ("98,34%"); ambil angka murni
    # supaya warna indikator benar-benar mengikuti target.
    try:
        numeric = float(str(value).replace("%", "").replace(",", ".").strip())
    except (TypeError, ValueError):
        numeric = None

    if numeric is None:
        color = MUTED
    else:
        _, color = status_of(numeric, target, polarity)

    card = add_rect(slide, x, y, w, h, WHITE, line=BORDER,
                    shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.08)
    add_rect(slide, x, y + Inches(0.12), Inches(0.07), h - Inches(0.24), color,
             shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.5)

    add_text(slide, x + Inches(0.18), y + Inches(0.12), w - Inches(0.25),
             Inches(0.28), label.upper(), size=9.5, bold=True, color=GRAY)

    add_text(slide, x + Inches(0.18), y + Inches(0.38), w - Inches(0.25),
             Inches(0.55), value, size=24, bold=True, color=NAVY)
    add_text(slide, x + Inches(0.18) + Inches(0.02), y + Inches(0.88),
             w - Inches(0.25), Inches(0.22),
             f"Target {target:g}{unit}", size=9, color=MUTED)

    if note:
        add_text(slide, x + Inches(0.18), y + h - Inches(0.34), w - Inches(0.25),
                 Inches(0.24), note, size=8.5, color=MUTED)


def base_slide(prs, title, kicker=None, periode=""):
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
             title, size=26, bold=True, color=NAVY)

    # footer
    add_rect(slide, Inches(0.62), Inches(7.02), Inches(12.1), Emu(9525), BORDER)
    add_text(slide, Inches(0.62), Inches(7.08), Inches(9.5), Inches(0.25),
             f"PT ELEKTROPLATING SUPERINDO (EPINDO)  •  Admin AI Agent  •  {periode}",
             size=8.5, color=MUTED)
    add_text(slide, Inches(11.9), Inches(7.08), Inches(0.85), Inches(0.25),
             f"{len(prs.slides):02d}", size=9, bold=True, color=NAVY,
             align=PP_ALIGN.RIGHT)
    return slide


def style_chart(chart, legend=True, labels=True, number_format="0.0",
                font_size=9, label_position=XL_LABEL_POSITION.OUTSIDE_END,
                gridlines=True):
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
    va.has_major_gridlines = gridlines
    if gridlines:
        va.major_gridlines.format.line.color.rgb = RGBColor(0xE8, 0xEC, 0xF2)
        va.major_gridlines.format.line.width = Pt(0.75)
    va.tick_labels.font.size = Pt(9)
    va.tick_labels.font.color.rgb = MUTED

    ca = chart.category_axis
    ca.tick_labels.font.size = Pt(10)
    ca.tick_labels.font.color.rgb = DARK
    ca.format.line.color.rgb = BORDER

    if labels:
        plot = chart.plots[0]
        plot.has_data_labels = True
        dl = plot.data_labels
        dl.font.size = Pt(9)
        dl.font.bold = True
        dl.font.color.rgb = NAVY
        dl.number_format = number_format
        dl.number_format_is_linked = False
        try:
            dl.position = label_position
        except Exception:
            pass


def add_table(slide, rows, x, y, w, h, col_widths, header=True,
              font_size=10.5, row_height=0.36):
    shape = slide.shapes.add_table(len(rows), len(rows[0]), x, y, w, h)
    table = shape.table
    total = sum(col_widths)
    for i, cw in enumerate(col_widths):
        table.columns[i].width = Inches(w.inches * cw / total)

    for r_idx, row in enumerate(rows):
        table.rows[r_idx].height = Inches(row_height)
        for c_idx, value in enumerate(row):
            cell = table.cell(r_idx, c_idx)
            cell.margin_left = Inches(0.08)
            cell.margin_right = Inches(0.08)
            cell.margin_top = Inches(0.02)
            cell.margin_bottom = Inches(0.02)
            cell.vertical_anchor = MSO_ANCHOR.MIDDLE
            tf = cell.text_frame
            tf.clear()
            p = tf.paragraphs[0]
            run = p.add_run()
            run.text = str(value)
            run.font.name = FONT
            run.font.size = Pt(font_size)
            run.font.color.rgb = WHITE if (header and r_idx == 0) else DARK
            run.font.bold = (header and r_idx == 0)
            cell.fill.solid()
            if header and r_idx == 0:
                cell.fill.fore_color.rgb = NAVY
            else:
                cell.fill.fore_color.rgb = WHITE if r_idx % 2 == 1 else LIGHT
    return table


# ---------------------------------------------------------------- slides
def slide_cover(prs, data):
    slide = prs.slides.add_slide(prs.slide_layouts[6])
    add_rect(slide, 0, 0, SW, SH, NAVY)

    # dekorasi
    add_rect(slide, Inches(10.4), Inches(-1.2), Inches(5.2), Inches(5.2), NAVY_2,
             shape=MSO_SHAPE.OVAL)
    add_rect(slide, Inches(11.6), Inches(3.4), Inches(3.6), Inches(3.6), TEAL,
             shape=MSO_SHAPE.OVAL)
    add_rect(slide, Inches(-1.2), Inches(5.9), Inches(4.4), Inches(4.4), NAVY_2,
             shape=MSO_SHAPE.OVAL)

    add_text(slide, Inches(0.9), Inches(0.9), Inches(9.5), Inches(0.3),
             "LAPORAN MANAJEMEN  •  " + data["periode"].upper(),
             size=11, bold=True, color=RGBColor(0x8F, 0xD4, 0xD4))

    add_text(slide, Inches(0.9), Inches(1.55), Inches(11.2), Inches(1.9),
             "Produksi, NG &\nPerforma Line", size=46, bold=True, color=WHITE,
             spacing=0.95)

    add_text(slide, Inches(0.9), Inches(3.55), Inches(10.8), Inches(0.5),
             "Laporan presentasi hasil produksi, kualitas, dan performa seluruh line",
             size=17, color=RGBColor(0xD6, 0xDE, 0xEC))

    # chips KPI
    chips = [
        ("OEE", f"{data['summary']['oee']['actual']:.2f}%"),
        ("NG INTERNAL", f"{data['summary']['ng']['actual']:.2f}%"),
        ("OTD", f"{data['summary']['otd']['actual']:.1f}%"),
    ]
    x = Inches(0.9)
    for label, value in chips:
        add_rect(slide, x, Inches(4.35), Inches(2.75), Inches(1.05),
                 RGBColor(0x2A, 0x3D, 0x66), line=RGBColor(0x3C, 0x55, 0x86),
                 shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.12)
        add_text(slide, x + Inches(0.22), Inches(4.47), Inches(2.4), Inches(0.24),
                 label, size=9, bold=True, color=RGBColor(0x8F, 0xD4, 0xD4))
        add_text(slide, x + Inches(0.22), Inches(4.71), Inches(2.4), Inches(0.5),
                 value, size=22, bold=True, color=WHITE)
        x += Inches(3.0)

    add_text(slide, Inches(0.9), Inches(6.15), Inches(11.0), Inches(0.3),
             "PT ELEKTROPLATING SUPERINDO (EPINDO)", size=12, bold=True, color=WHITE)
    add_text(slide, Inches(0.9), Inches(6.47), Inches(11.0), Inches(0.3),
             f"Disusun otomatis oleh EPINDO Admin AI Agent  •  {data['generated']}",
             size=9.5, color=RGBColor(0xA9, 0xB6, 0xCC))
    add_text(slide, Inches(0.9), Inches(6.78), Inches(11.0), Inches(0.3),
             "Data internal — verifikasi sebelum dipublikasikan.",
             size=8.5, italic=True, color=RGBColor(0x8F, 0x9C, 0xB3))
    return slide


def slide_summary(prs, data, periode):
    s = data["summary"]
    slide = base_slide(prs, "Ringkasan Eksekutif", "SOROTAN PERFORMA", periode)

    cards = [
        ("OEE", s["oee"], "max"),
        ("NG INTERNAL", s["ng"], "min"),
        ("ON-TIME DELIVERY", s["otd"], "max"),
        ("PRODUKTIVITAS OPAC", s["opac"], "max"),
    ]
    x = Inches(0.62)
    for label, k, pol in cards:
        kpi_card(slide, x, Inches(1.28), Inches(2.92), Inches(1.55),
                 label, f"{k['actual']:.2f}%", float(k["target"] or 0), "%", pol)
        x += Inches(3.06)

    cards2 = [
        ("REWORK", s["rework"], "min"),
        ("KEPATUHAN SOP", s["sop"], "max"),
        ("QCPC RATA-RATA", {"actual": s["qcpc_avg"], "target": 100}, "max"),
    ]
    x = Inches(0.62)
    for label, k, pol in cards2:
        kpi_card(slide, x, Inches(2.97), Inches(3.94), Inches(1.45),
                 label, f"{k['actual']:.2f}%", float(k["target"] or 0), "%", pol)
        x += Inches(4.08)

    add_rect(slide, Inches(0.62), Inches(4.62), Inches(12.1), Inches(2.15), LIGHT,
             shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.05)

    bullets = data["findings"][:4]
    add_text(slide, Inches(0.9), Inches(4.78), Inches(3.2), Inches(0.3),
             "YANG PERLU DIPERHATIKAN", size=10, bold=True, color=TEAL)
    add_bullets(slide, Inches(0.9), Inches(5.08), Inches(11.55), Inches(1.55),
                bullets, size=11.5, space_after=4)
    return slide


def slide_output(prs, data, periode):
    slide = base_slide(prs, "Output Produksi per Line", "PRODUKSI", periode)
    lines = data["lines"]
    total = sum(l["output_dm2"] for l in lines)

    add_text(slide, Inches(0.62), Inches(1.18), Inches(8.2), Inches(0.3),
             f"Total output Desember: {total/1_000_000:.2f} juta dm²",
             size=12, bold=True, color=TEAL)

    cd = CategoryChartData()
    cd.categories = [l["code"] for l in lines]
    cd.add_series("Output (juta dm²)", [round(l["output_dm2"] / 1_000_000, 2) for l in lines])

    gf = slide.shapes.add_chart(XL_CHART_TYPE.COLUMN_CLUSTERED,
                                Inches(0.62), Inches(1.55), Inches(8.1), Inches(4.95), cd)
    chart = gf.chart
    style_chart(chart, legend=False, number_format='0.0" jt"')
    chart.value_axis.has_major_gridlines = False
    chart.plots[0].gap_width = 55

    series = chart.series[0]
    for i, l in enumerate(lines):
        pt = series.points[i]
        pt.format.fill.solid()
        pt.format.fill.fore_color.rgb = TEAL if i % 2 == 0 else TEAL_DARK

    # panel insight
    add_rect(slide, Inches(8.95), Inches(1.55), Inches(3.78), Inches(4.95), LIGHT,
             shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.05)
    add_text(slide, Inches(9.15), Inches(1.72), Inches(3.4), Inches(0.3),
             "INSIGHT", size=10, bold=True, color=TEAL)

    top = max(lines, key=lambda l: l["output_dm2"])
    low = min(lines, key=lambda l: l["output_dm2"])
    add_bullets(slide, Inches(9.15), Inches(2.05), Inches(3.4), Inches(2.2), [
        f"{top['code']} menyumbang output terbesar: {top['output_dm2']/1_000_000:.2f} juta dm².",
        f"{low['code']} output terkecil: {low['output_dm2']/1_000_000:.2f} juta dm².",
        f"Rata-rata output per line: {total/len(lines)/1_000_000:.2f} juta dm².",
    ], size=11, space_after=5)

    add_text(slide, Inches(9.15), Inches(4.55), Inches(3.4), Inches(0.3),
             "AKSI CEPAT", size=10, bold=True, color=CORAL)
    add_bullets(slide, Inches(9.15), Inches(4.85), Inches(3.4), Inches(1.4), [
        "Pastikan line dengan output rendah mendapat prioritas loading.",
        "Cek hambatan mesin/abnormalitas sebelum menambah shift.",
    ], size=10.5, bullet_color=CORAL, space_after=5)
    return slide


def slide_incoming(prs, data, periode):
    slide = base_slide(prs, "Pencapaian Incoming vs Plan", "PRODUKSI", periode)
    lines = data["lines"]

    below = [l for l in lines if l["incoming_pct"] < 100]
    add_text(slide, Inches(0.62), Inches(1.18), Inches(12.0), Inches(0.3),
             f"{len(below)} dari {len(lines)} line masih di bawah rencana incoming",
             size=12, bold=True, color=CORAL if below else GREEN)

    cd = CategoryChartData()
    cd.categories = [l["code"] for l in lines]
    cd.add_series("Plan (ribu dm²)", [round(l["incoming_plan"] / 1000, 1) for l in lines])
    cd.add_series("Realisasi (ribu dm²)", [round(l["incoming_actual"] / 1000, 1) for l in lines])

    gf = slide.shapes.add_chart(XL_CHART_TYPE.COLUMN_CLUSTERED,
                                Inches(0.62), Inches(1.55), Inches(8.4), Inches(4.55), cd)
    chart = gf.chart
    style_chart(chart, legend=True, number_format='#,##0')
    chart.plots[0].gap_width = 55
    chart.plots[0].overlap = -8
    chart.series[0].format.fill.solid()
    chart.series[0].format.fill.fore_color.rgb = RGBColor(0xC9, 0xD3, 0xE0)
    chart.series[1].format.fill.solid()
    chart.series[1].format.fill.fore_color.rgb = TEAL

    add_rect(slide, Inches(9.2), Inches(1.55), Inches(3.52), Inches(4.55), LIGHT,
             shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.05)
    add_text(slide, Inches(9.4), Inches(1.72), Inches(3.1), Inches(0.3),
             "LINE DI BAWAH PLAN", size=10, bold=True, color=CORAL)

    y = Inches(2.05)
    for l in sorted(below, key=lambda x: x["incoming_pct"])[:5]:
        add_rect(slide, Inches(9.4), y, Inches(3.1), Inches(0.52), WHITE, line=BORDER,
                 shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.12)
        add_text(slide, Inches(9.55), y + Inches(0.07), Inches(1.0), Inches(0.3),
                 l["code"], size=11, bold=True, color=NAVY)
        add_text(slide, Inches(10.45), y + Inches(0.07), Inches(1.0), Inches(0.3),
                 f"{l['incoming_pct']:.1f}%", size=11, bold=True, color=CORAL,
                 align=PP_ALIGN.RIGHT)
        add_text(slide, Inches(11.35), y + Inches(0.07), Inches(0.95), Inches(0.3),
                 f"gap {100-l['incoming_pct']:.1f}%", size=8.5, color=MUTED,
                 align=PP_ALIGN.RIGHT)
        y += Inches(0.62)

    add_text(slide, Inches(9.4), Inches(5.35), Inches(3.1), Inches(0.6),
             "Fokus: keseimbangan plan–realisasi dan kesiapan line.",
             size=10, italic=True, color=GRAY)
    return slide


def slide_productivity(prs, data, periode):
    slide = base_slide(prs, "Produktivitas Line vs Target", "PRODUKSI", periode)
    lines = data["lines"]

    cd = CategoryChartData()
    cd.categories = [l["code"] for l in lines]
    cd.add_series("Aktual", [round(l["productivity"], 1) for l in lines])
    cd.add_series("Target", [round(l["productivity_target"], 1) for l in lines])

    gf = slide.shapes.add_chart(XL_CHART_TYPE.BAR_CLUSTERED,
                                Inches(0.62), Inches(1.25), Inches(8.4), Inches(5.35), cd)
    chart = gf.chart
    style_chart(chart, legend=True, number_format='0.0')
    chart.plots[0].gap_width = 55
    chart.plots[0].overlap = -8
    chart.series[0].format.fill.solid()
    chart.series[0].format.fill.fore_color.rgb = TEAL
    chart.series[1].format.fill.solid()
    chart.series[1].format.fill.fore_color.rgb = RGBColor(0xC9, 0xD3, 0xE0)

    add_rect(slide, Inches(9.2), Inches(1.25), Inches(3.52), Inches(5.35), LIGHT,
             shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.05)
    add_text(slide, Inches(9.4), Inches(1.42), Inches(3.1), Inches(0.3),
             "GAP PRODUKTIVITAS", size=10, bold=True, color=CORAL)

    y = Inches(1.78)
    for l in lines:
        if l["productivity_target"] <= 0:
            continue
        gap = (l["productivity"] / l["productivity_target"] - 1) * 100
        color = GREEN if gap >= 0 else (GOLD if gap > -5 else CORAL)
        add_text(slide, Inches(9.4), y, Inches(1.0), Inches(0.26),
                 l["code"], size=10.5, bold=True, color=NAVY)
        add_text(slide, Inches(10.45), y, Inches(1.0), Inches(0.26),
                 f"{l['productivity']:.1f}", size=10.5, color=DARK, align=PP_ALIGN.RIGHT)
        add_text(slide, Inches(11.55), y, Inches(0.95), Inches(0.26),
                 f"{gap:+.1f}%", size=10.5, bold=True, color=color, align=PP_ALIGN.RIGHT)
        y += Inches(0.34)

    below = [l for l in lines if l["productivity_target"] > 0 and l["productivity"] < l["productivity_target"]]
    add_text(slide, Inches(9.4), Inches(4.35), Inches(3.1), Inches(0.3),
             f"{len(below)} line di bawah target", size=11, bold=True,
             color=CORAL if below else GREEN)
    add_text(slide, Inches(9.4), Inches(4.72), Inches(3.1), Inches(1.3),
             "Prioritaskan RCA, standar kerja, dan keseimbangan beban manpower "
             "pada line dengan gap terbesar.", size=10.5, color=GRAY)
    return slide


def slide_quality(prs, data, periode):
    s = data["summary"]
    slide = base_slide(prs, "Kualitas: NG, Rework & QCPC", "KUALITAS", periode)

    cards = [
        ("NG / INTERNAL REJECT", s["ng"], "min"),
        ("REWORK", s["rework"], "min"),
        ("KEPATUHAN SOP", s["sop"], "max"),
        ("QCPC RATA-RATA", {"actual": s["qcpc_avg"], "target": 100}, "max"),
    ]
    x = Inches(0.62)
    for label, k, pol in cards:
        kpi_card(slide, x, Inches(1.3), Inches(2.92), Inches(1.45),
                 label, f"{k['actual']:.2f}%", float(k["target"] or 0), "%", pol)
        x += Inches(3.06)

    lines = data["lines"]
    cd = CategoryChartData()
    cd.categories = [l["code"] for l in lines]
    cd.add_series("QCPC (%)", [round(l["qcpc_pct"], 1) for l in lines])

    gf = slide.shapes.add_chart(XL_CHART_TYPE.COLUMN_CLUSTERED,
                                Inches(0.62), Inches(3.0), Inches(7.9), Inches(3.35), cd)
    chart = gf.chart
    style_chart(chart, legend=False, number_format='0.0"%"')
    chart.value_axis.minimum_scale = 0
    chart.value_axis.maximum_scale = 100
    chart.plots[0].gap_width = 55

    series = chart.series[0]
    for i, l in enumerate(lines):
        pt = series.points[i]
        pt.format.fill.solid()
        pt.format.fill.fore_color.rgb = CORAL if l["qcpc_pct"] < 75 else (GOLD if l["qcpc_pct"] < 80 else TEAL)

    add_rect(slide, Inches(8.75), Inches(3.0), Inches(3.97), Inches(3.35), LIGHT,
             shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.05)
    add_text(slide, Inches(8.95), Inches(3.15), Inches(3.5), Inches(0.3),
             "CATATAN KUALITAS", size=10, bold=True, color=TEAL)

    low = sorted(lines, key=lambda x: x["qcpc_pct"])[:3]
    add_bullets(slide, Inches(8.95), Inches(3.48), Inches(3.55), Inches(2.7), [
        "QCPC terendah: " + ", ".join(f"{l['code']} {l['qcpc_pct']:.1f}%" for l in low) + ".",
        f"NG {s['ng']['actual']:.2f}% vs target {float(s['ng']['target']):.2f}% ({(s['ng']['actual']-float(s['ng']['target'])):+.2f} pp).",
        f"Rework {s['rework']['actual']:.2f}% vs target {float(s['rework']['target']):.2f}%.",
        "Parameter proses dan disiplin SOP menjadi akar masalah utama.",
    ], size=10.5, space_after=5)
    return slide


def slide_manpower(prs, data, periode):
    slide = base_slide(prs, "Manpower vs Standar", "PRODUKSI", periode)
    lines = data["lines"]

    cd = CategoryChartData()
    cd.categories = [l["code"] for l in lines]
    cd.add_series("Manpower aktual", [round(l["manpower_actual"], 1) for l in lines])
    cd.add_series("Standar", [round(l["manpower_standard"], 1) for l in lines])

    gf = slide.shapes.add_chart(XL_CHART_TYPE.COLUMN_CLUSTERED,
                                Inches(0.62), Inches(1.25), Inches(8.4), Inches(5.02), cd)
    chart = gf.chart
    style_chart(chart, legend=True, number_format='0.0')
    chart.plots[0].gap_width = 55
    chart.plots[0].overlap = -8
    chart.series[0].format.fill.solid()
    chart.series[0].format.fill.fore_color.rgb = CORAL
    chart.series[1].format.fill.solid()
    chart.series[1].format.fill.fore_color.rgb = RGBColor(0xC9, 0xD3, 0xE0)

    add_rect(slide, Inches(9.2), Inches(1.25), Inches(3.52), Inches(5.02), LIGHT,
             shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.05)
    add_text(slide, Inches(9.4), Inches(1.42), Inches(3.1), Inches(0.3),
             "SELISIH MANPOWER", size=10, bold=True, color=CORAL)

    y = Inches(1.78)
    for l in lines:
        gap = l["manpower_actual"] - l["manpower_standard"]
        color = CORAL if gap > 0 else GREEN
        add_text(slide, Inches(9.4), y, Inches(1.0), Inches(0.26),
                 l["code"], size=10.5, bold=True, color=NAVY)
        add_text(slide, Inches(10.35), y, Inches(1.05), Inches(0.26),
                 f"{l['manpower_actual']:.1f} / {l['manpower_standard']:.1f}",
                 size=10, color=DARK, align=PP_ALIGN.RIGHT)
        add_text(slide, Inches(11.5), y, Inches(1.0), Inches(0.26),
                 f"{gap:+.1f}", size=10.5, bold=True, color=color, align=PP_ALIGN.RIGHT)
        y += Inches(0.34)

    over = [l for l in lines if l["manpower_actual"] > l["manpower_standard"]]
    add_text(slide, Inches(9.4), Inches(4.15), Inches(3.1), Inches(0.3),
             f"{len(over)} line di atas standar", size=11, bold=True, color=CORAL)
    add_text(slide, Inches(9.4), Inches(4.5), Inches(3.1), Inches(1.5),
             "Review loading, pembagian shift, dan standar manpower. "
             "Pastikan pengurangan manpower tidak menurunkan output/kualitas.",
             size=10.5, color=GRAY)
    return slide


def slide_findings(prs, data, periode):
    slide = base_slide(prs, "Temuan Utama", "KESIMPULAN", periode)

    items = data["findings"][:6]
    positions = [
        (Inches(0.62), Inches(1.3)),
        (Inches(4.72), Inches(1.3)),
        (Inches(8.82), Inches(1.3)),
        (Inches(0.62), Inches(3.45)),
        (Inches(4.72), Inches(3.45)),
        (Inches(8.82), Inches(3.45)),
    ]

    for i, (text, (x, y)) in enumerate(zip(items, positions), start=1):
        add_rect(slide, x, y, Inches(3.85), Inches(1.85), LIGHT, line=BORDER,
                 shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.06)
        add_rect(slide, x + Inches(0.2), y + Inches(0.2), Inches(0.42), Inches(0.42),
                 CORAL if i <= 3 else GOLD, shape=MSO_SHAPE.OVAL)
        add_text(slide, x + Inches(0.2), y + Inches(0.22), Inches(0.42), Inches(0.3),
                 str(i), size=13, bold=True, color=WHITE, align=PP_ALIGN.CENTER)
        add_text(slide, x + Inches(0.75), y + Inches(0.2), Inches(2.9), Inches(1.5),
                 text, size=10.5, color=DARK, spacing=1.05)

    add_text(slide, Inches(0.62), Inches(5.65), Inches(12.1), Inches(0.3),
             "Catatan: angka berasal dari database EPINDO periode " + data["periode"] +
             " dan perlu diverifikasi sebelum dipublikasikan.", size=9.5, italic=True,
             color=MUTED)
    return slide


def slide_actions(prs, data, periode):
    slide = base_slide(prs, "Rencana Tindak Lanjut", "AKSI", periode)

    rows = [["#", "Aksi", "PIC", "Target"]]
    for a in data["actions"][:6]:
        rows.append([a["prioritas"], a["aksi"], a["pic"], a["target"]])

    add_table(slide, rows, Inches(0.62), Inches(1.3), Inches(12.1), Inches(4.6),
              [0.5, 7.3, 2.1, 1.6], font_size=10.5, row_height=0.55)

    add_rect(slide, Inches(0.62), Inches(6.05), Inches(12.1), Inches(0.72), NAVY,
             shape=MSO_SHAPE.ROUNDED_RECTANGLE, radius=0.1)
    add_text(slide, Inches(0.85), Inches(6.16), Inches(8.2), Inches(0.45),
             "Terima kasih — fokus pada eksekusi, bukan hanya angka.",
             size=14, bold=True, color=WHITE)
    add_text(slide, Inches(9.0), Inches(6.22), Inches(3.5), Inches(0.35),
             "Admin AI Agent • EPINDO", size=10, color=RGBColor(0xB8, 0xC6, 0xDC),
             align=PP_ALIGN.RIGHT)
    return slide


# ---------------------------------------------------------------- main
def main():
    if len(sys.argv) < 3:
        print("Usage: python generate_produksi_ppt.py <input.json> <output.pptx>")
        return 1

    input_path, output_path = sys.argv[1], sys.argv[2]
    with open(input_path, "r", encoding="utf-8") as fh:
        data = json.load(fh)

    prs = Presentation()
    prs.slide_width = SW
    prs.slide_height = SH
    periode = data.get("periode", "")

    slide_cover(prs, data)
    slide_summary(prs, data, periode)
    slide_output(prs, data, periode)
    slide_incoming(prs, data, periode)
    slide_productivity(prs, data, periode)
    slide_quality(prs, data, periode)
    slide_manpower(prs, data, periode)
    slide_findings(prs, data, periode)
    slide_actions(prs, data, periode)

    os.makedirs(os.path.dirname(output_path), exist_ok=True)
    prs.save(output_path)
    print(f"OK: {output_path}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
