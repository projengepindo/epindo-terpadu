#!/usr/bin/env python
# -*- coding: utf-8 -*-
"""
Generator presentasi Laporan Engineering Standar Industri (PPTX) dari JSON.

Dipakai oleh App\\Services\\EngAi\\EngAiReportExportService.
Usage: python generate_eng_ai_ppt.py <input.json> <output.pptx>
"""

import json
import sys

from pptx import Presentation
from pptx.dml.color import RGBColor
from pptx.enum.shapes import MSO_SHAPE
from pptx.enum.text import MSO_ANCHOR, PP_ALIGN
from pptx.util import Inches, Pt

# Palette konsisten dengan EPINDO
NAVY = RGBColor(0x1B, 0x2A, 0x4A)
NAVY_2 = RGBColor(0x24, 0x3B, 0x66)
TEAL = RGBColor(0x0E, 0x8F, 0x8F)
GREEN = RGBColor(0x10, 0xB9, 0x81)
CORAL = RGBColor(0xDC, 0x26, 0x26)
AMBER = RGBColor(0xD9, 0x77, 0x06)
BLUE_CAT = RGBColor(0x25, 0x63, 0xEB)
PURPLE = RGBColor(0x7C, 0x3A, 0xED)
CYAN = RGBColor(0x02, 0x84, 0xC7)
LIGHT = RGBColor(0xF4, 0xF7, 0xFB)
BORDER = RGBColor(0xDD, 0xE3, 0xEC)
GRAY = RGBColor(0x5B, 0x67, 0x7A)
MUTED = RGBColor(0xCB, 0xD5, 0xE1)
SKY = RGBColor(0x93, 0xC5, 0xFD)
DARK = RGBColor(0x11, 0x18, 0x27)
WHITE = RGBColor(0xFF, 0xFF, 0xFF)
FONT = "Segoe UI"

SW = Inches(13.333)
SH = Inches(7.5)


def set_bg(slide, color):
    bg = slide.background
    fill = bg.fill
    fill.solid()
    fill.fore_color.rgb = color


def add_rect(slide, x, y, w, h, fill_color, border_color=None):
    shp = slide.shapes.add_shape(MSO_SHAPE.RECTANGLE, x, y, w, h)
    shp.fill.solid()
    shp.fill.fore_color.rgb = fill_color
    if border_color is not None:
        shp.line.color.rgb = border_color
        shp.line.width = Pt(1)
    else:
        shp.line.fill.background()
    return shp


def add_text(slide, x, y, w, h, text, size=14, bold=False, color=DARK,
             align=PP_ALIGN.LEFT, anchor=MSO_ANCHOR.TOP):
    box = slide.shapes.add_textbox(x, y, w, h)
    tf = box.text_frame
    tf.clear()
    tf.word_wrap = True
    tf.vertical_anchor = anchor
    tf.margin_left = Inches(0.05)
    tf.margin_right = Inches(0.05)
    tf.margin_top = Inches(0.03)
    tf.margin_bottom = Inches(0.03)
    p = tf.paragraphs[0]
    p.alignment = align
    run = p.add_run()
    run.text = str(text)
    run.font.name = FONT
    run.font.size = Pt(size)
    run.font.bold = bold
    run.font.color.rgb = color
    return box


def add_cover_slide(prs, slide_data):
    slide = prs.slides.add_slide(prs.slide_layouts[6])
    set_bg(slide, NAVY)

    # Side accent strip
    add_rect(slide, Inches(0), Inches(0), Inches(0.28), SH, GREEN)
    # Top small accent bar
    add_rect(slide, Inches(0.85), Inches(0.95), Inches(1.8), Inches(0.08), GREEN)

    # Company badge
    add_text(
        slide, Inches(0.85), Inches(1.18), Inches(11.5), Inches(0.45),
        "PT EPINDO  ·  ENGINEERING TECHNICAL REPORT (ISO 9001 / IATF 16949)",
        size=13, bold=True, color=GREEN,
    )

    # Title
    title = str(slide_data.get("title") or "Engineering Technical Report")
    title_size = 32 if len(title) <= 65 else 26
    add_text(
        slide, Inches(0.85), Inches(1.85), Inches(11.5), Inches(2.2),
        title, size=title_size, bold=True, color=WHITE,
    )

    # Subtitle
    subtitle = str(slide_data.get("subtitle") or "")
    if subtitle:
        add_text(
            slide, Inches(0.85), Inches(4.25), Inches(11.5), Inches(0.75),
            subtitle, size=16, bold=False, color=SKY,
        )

    # Metadata panel
    meta_lines = slide_data.get("meta") or []
    if meta_lines:
        add_rect(slide, Inches(0.85), Inches(5.3), Inches(11.5), Inches(1.45), NAVY_2)
        box = slide.shapes.add_textbox(Inches(1.1), Inches(5.45), Inches(11.0), Inches(1.2))
        tf = box.text_frame
        tf.clear()
        tf.word_wrap = True
        for idx, line in enumerate(meta_lines):
            p = tf.paragraphs[0] if idx == 0 else tf.add_paragraph()
            p.space_after = Pt(4)
            run = p.add_run()
            run.text = str(line)
            run.font.name = FONT
            run.font.size = Pt(12.5)
            run.font.color.rgb = MUTED


def add_content_slide(prs, slide_data, slide_num, total_slides, doc_code):
    slide = prs.slides.add_slide(prs.slide_layouts[6])
    set_bg(slide, LIGHT)

    # Top header bar + accent line
    add_rect(slide, Inches(0), Inches(0), SW, Inches(1.08), NAVY)
    add_rect(slide, Inches(0), Inches(1.08), SW, Inches(0.06), GREEN)

    # Slide title
    title = str(slide_data.get("title") or "")
    title_size = 21 if len(title) <= 60 else 18
    add_text(
        slide, Inches(0.55), Inches(0.22), Inches(12.2), Inches(0.7),
        title, size=title_size, bold=True, color=WHITE, anchor=MSO_ANCHOR.MIDDLE,
    )

    # White content card
    add_rect(slide, Inches(0.55), Inches(1.38), Inches(12.23), Inches(5.45), WHITE, BORDER)

    bullets = slide_data.get("bullets") or ["-"]
    font_size = 14 if len(bullets) <= 6 else (12.5 if len(bullets) <= 8 else 11.5)

    box = slide.shapes.add_textbox(Inches(0.85), Inches(1.58), Inches(11.65), Inches(5.05))
    tf = box.text_frame
    tf.clear()
    tf.word_wrap = True

    for idx, item in enumerate(bullets):
        p = tf.paragraphs[0] if idx == 0 else tf.add_paragraph()
        p.space_after = Pt(8 if len(bullets) <= 6 else 5)
        p.line_spacing = 1.15

        r_bul = p.add_run()
        r_bul.text = "▪  "
        r_bul.font.name = FONT
        r_bul.font.size = Pt(font_size)
        r_bul.font.bold = True
        r_bul.font.color.rgb = TEAL

        r_txt = p.add_run()
        r_txt.text = str(item)
        r_txt.font.name = FONT
        r_txt.font.size = Pt(font_size)
        r_txt.font.color.rgb = DARK

    # Footer
    footer_text = f"PT EPINDO  ·  {doc_code}  ·  Slide {slide_num} / {total_slides}"
    add_text(
        slide, Inches(0.55), Inches(6.98), Inches(12.23), Inches(0.35),
        footer_text, size=10, color=GRAY, align=PP_ALIGN.RIGHT,
    )


def add_fishbone_slide(prs, slide_data, slide_num, total_slides, doc_code):
    """Render visual Diagram Fishbone (Ishikawa 4M1E) native PowerPoint vector shapes."""
    slide = prs.slides.add_slide(prs.slide_layouts[6])
    set_bg(slide, LIGHT)

    # Top Header Bar
    add_rect(slide, Inches(0), Inches(0), SW, Inches(1.02), NAVY)
    add_rect(slide, Inches(0), Inches(1.02), SW, Inches(0.06), GREEN)
    add_text(
        slide, Inches(0.55), Inches(0.18), Inches(12.2), Inches(0.68),
        str(slide_data.get("title") or "Diagram Fishbone (Ishikawa — Analisis 4M1E)"),
        size=20, bold=True, color=WHITE, anchor=MSO_ANCHOR.MIDDLE,
    )

    categories = slide_data.get("categories") or {}
    effect = str(slide_data.get("effect") or "Masalah Kualitas / Proses")

    # Tulang punggung utama (Spine) di tengah secara horizontal
    spine_y = Inches(4.02)
    add_rect(slide, Inches(0.45), spine_y, Inches(9.75), Inches(0.08), NAVY)

    # Panah ujung spine menuju Head (Effect)
    arrow = slide.shapes.add_shape(MSO_SHAPE.ISOSCELES_TRIANGLE, Inches(10.08), Inches(3.86), Inches(0.32), Inches(0.40))
    arrow.rotation = 90.0
    arrow.fill.solid()
    arrow.fill.fore_color.rgb = NAVY
    arrow.line.fill.background()

    # Kepala Ikan (Effect / Problem Box) di sisi kanan
    head = slide.shapes.add_shape(MSO_SHAPE.ROUNDED_RECTANGLE, Inches(10.42), Inches(2.95), Inches(2.55), Inches(2.22))
    head.fill.solid()
    head.fill.fore_color.rgb = CORAL
    head.line.color.rgb = NAVY
    head.line.width = Pt(1.5)
    add_text(
        slide, Inches(10.52), Inches(3.08), Inches(2.35), Inches(0.35),
        "EFFECT / MASALAH", size=10, bold=True, color=WHITE, align=PP_ALIGN.CENTER,
    )
    add_text(
        slide, Inches(10.52), Inches(3.45), Inches(2.35), Inches(1.62),
        effect, size=12, bold=True, color=WHITE, align=PP_ALIGN.CENTER, anchor=MSO_ANCHOR.MIDDLE,
    )

    # Susun cabang atas (Man, Machine, Material) & cabang bawah (Method, Environment, Measurement)
    top_keys = [k for k in ["Man", "Machine", "Material"] if k in categories]
    bot_keys = [k for k in ["Method", "Environment", "Measurement"] if k in categories]

    cat_colors = {
        "Man": BLUE_CAT,
        "Machine": AMBER,
        "Material": TEAL,
        "Method": PURPLE,
        "Environment": GREEN,
        "Measurement": CYAN,
    }

    def draw_branch(cat_name, items, x_pos, is_top):
        col = cat_colors.get(cat_name, NAVY)
        card_w = Inches(3.05)
        card_h = Inches(2.15)
        if is_top:
            card_y = Inches(1.30)
            rib_y = Inches(3.45)
            rib_h = Inches(0.57)
        else:
            card_y = Inches(4.62)
            rib_y = Inches(4.10)
            rib_h = Inches(0.52)

        # Garis penghubung (rib) ke spine
        add_rect(slide, x_pos + Inches(1.48), rib_y, Inches(0.06), rib_h, col)

        # Kartu kategori
        add_rect(slide, x_pos, card_y, card_w, card_h, WHITE, col)
        # Header kategori
        add_rect(slide, x_pos, card_y, card_w, Inches(0.36), col)
        add_text(
            slide, x_pos + Inches(0.08), card_y + Inches(0.03), card_w - Inches(0.16), Inches(0.30),
            cat_name.upper(), size=11, bold=True, color=WHITE, align=PP_ALIGN.CENTER, anchor=MSO_ANCHOR.MIDDLE,
        )

        # Daftar penyebab
        box = slide.shapes.add_textbox(x_pos + Inches(0.10), card_y + Inches(0.42), card_w - Inches(0.20), card_h - Inches(0.48))
        tf = box.text_frame
        tf.clear()
        tf.word_wrap = True
        for i, txt in enumerate((items or ["-"])[:3]):
            p = tf.paragraphs[0] if i == 0 else tf.add_paragraph()
            p.space_after = Pt(4)
            p.line_spacing = 1.08
            r1 = p.add_run()
            r1.text = "• "
            r1.font.name = FONT
            r1.font.size = Pt(10)
            r1.font.bold = True
            r1.font.color.rgb = col
            r2 = p.add_run()
            r2.text = str(txt)
            r2.font.name = FONT
            r2.font.size = Pt(9.5)
            r2.font.color.rgb = DARK

    top_xs = [Inches(0.45), Inches(3.70), Inches(6.95)]
    for i, k in enumerate(top_keys[:3]):
        draw_branch(k, categories.get(k, []), top_xs[i], True)

    bot_xs = [Inches(1.15), Inches(5.35)] if len(bot_keys) <= 2 else [Inches(0.45), Inches(3.70), Inches(6.95)]
    for i, k in enumerate(bot_keys[:3]):
        draw_branch(k, categories.get(k, []), bot_xs[i], False)

    footer_text = f"PT EPINDO  ·  {doc_code}  ·  Diagram Fishbone (4M1E)  ·  Slide {slide_num} / {total_slides}"
    add_text(
        slide, Inches(0.55), Inches(6.98), Inches(12.23), Inches(0.35),
        footer_text, size=10, color=GRAY, align=PP_ALIGN.RIGHT,
    )


def main():
    if len(sys.argv) < 3:
        sys.stderr.write("Usage: generate_eng_ai_ppt.py <input.json> <output.pptx>\n")
        sys.exit(2)

    in_path = sys.argv[1]
    out_path = sys.argv[2]

    with open(in_path, "r", encoding="utf-8") as f:
        payload = json.load(f)

    slides = payload.get("slides") or []
    doc_code = str(payload.get("doc_code") or "ENG-RPT")

    prs = Presentation()
    prs.slide_width = SW
    prs.slide_height = SH

    total = len(slides)
    for idx, s in enumerate(slides, start=1):
        kind = s.get("kind")
        if kind == "cover":
            add_cover_slide(prs, s)
        elif kind == "fishbone":
            add_fishbone_slide(prs, s, idx, total, doc_code)
        else:
            add_content_slide(prs, s, idx, total, doc_code)

    prs.save(out_path)


if __name__ == "__main__":
    main()
