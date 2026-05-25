#!/usr/bin/env python3
"""将《为什么需要 Harness 工程》Markdown 转为排版精美的 Word 文档"""

import re
import io
from pathlib import Path
from docx import Document
from docx.shared import Pt, Cm, RGBColor
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.enum.table import WD_TABLE_ALIGNMENT
from docx.oxml.ns import qn, nsdecls
from docx.oxml import parse_xml

BASE = Path(__file__).resolve().parent.parent
MD_PATH = BASE / "docs" / "为什么需要Harness工程.md"
OUT_PATH = BASE / "docs" / "为什么需要Harness工程.docx"
FIG_DIR = BASE / "docs" / "harness-figures"


def set_east_asia_font(style, font_name):
    rpr = style.element.get_or_add_rPr()
    ea = rpr.find(qn("w:rFonts"))
    if ea is None:
        ea = parse_xml(f'<w:rFonts {nsdecls("w")} w:eastAsia="{font_name}"/>')
        rpr.append(ea)
    else:
        ea.set(qn("w:eastAsia"), font_name)


def set_run_east_asia(run, font_name):
    rpr = run._r.get_or_add_rPr()
    ea = rpr.find(qn("w:rFonts"))
    if ea is None:
        ea = parse_xml(f'<w:rFonts {nsdecls("w")} w:eastAsia="{font_name}"/>')
        rpr.append(ea)
    else:
        ea.set(qn("w:eastAsia"), font_name)


def create_document():
    doc = Document()
    s = doc.sections[0]
    s.page_width = Cm(21); s.page_height = Cm(29.7)
    s.top_margin = Cm(2.54); s.bottom_margin = Cm(2.54)
    s.left_margin = Cm(3.17); s.right_margin = Cm(3.17)
    setup_styles(doc)
    return doc


def setup_styles(doc):
    styles = doc.styles
    normal = styles["Normal"]
    normal.font.name = "仿宋"
    normal.font.size = Pt(12)
    normal.paragraph_format.line_spacing = 1.5
    normal.paragraph_format.space_after = Pt(6)
    set_east_asia_font(normal, "仿宋")
    for name, font, size, bold, align in [
        ("Heading 1", "黑体", 22, True, WD_ALIGN_PARAGRAPH.CENTER),
        ("Heading 2", "黑体", 16, True, None),
        ("Heading 3", "黑体", 14, True, None),
        ("Heading 4", "楷体", 13, True, None),
    ]:
        s = styles[name]
        s.font.name = font; s.font.size = Pt(size)
        s.font.bold = bold
        s.font.color.rgb = RGBColor(0x1A, 0x56, 0xDB)
        s.paragraph_format.space_before = Pt(14)
        s.paragraph_format.space_after = Pt(6)
        if align:
            s.paragraph_format.alignment = align
        set_east_asia_font(s, font)
    cap = styles.add_style("FigCaption", 1)
    cap.font.name = "楷体"; cap.font.size = Pt(10)
    cap.font.color.rgb = RGBColor(0x66, 0x66, 0x66)
    cap.paragraph_format.alignment = WD_ALIGN_PARAGRAPH.CENTER
    cap.paragraph_format.space_before = Pt(4)
    cap.paragraph_format.space_after = Pt(12)
    set_east_asia_font(cap, "楷体")


def add_cover_page(doc):
    for _ in range(5):
        doc.add_paragraph("")
    p = doc.add_paragraph()
    p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    r = p.add_run("为什么需要")
    r.font.name = "黑体"; r.font.size = Pt(28)
    r.font.color.rgb = RGBColor(0x1F, 0x29, 0x37); r.bold = True
    set_run_east_asia(r, "黑体")
    p2 = doc.add_paragraph()
    p2.alignment = WD_ALIGN_PARAGRAPH.CENTER
    r2 = p2.add_run("Harness 工程")
    r2.font.name = "黑体"; r2.font.size = Pt(36)
    r2.font.color.rgb = RGBColor(0x1A, 0x56, 0xDB); r2.bold = True
    set_run_east_asia(r2, "黑体")
    doc.add_paragraph("")
    p3 = doc.add_paragraph()
    p3.alignment = WD_ALIGN_PARAGRAPH.CENTER
    r3 = p3.add_run("━" * 25)
    r3.font.color.rgb = RGBColor(0xCC, 0xCC, 0xCC); r3.font.size = Pt(12)
    for _ in range(2):
        doc.add_paragraph("")
    p4 = doc.add_paragraph()
    p4.alignment = WD_ALIGN_PARAGRAPH.CENTER
    r4 = p4.add_run("从陪聊到解决真实问题：AI 应用的三次范式跃迁")
    r4.font.name = "楷体"; r4.font.size = Pt(16)
    r4.font.color.rgb = RGBColor(0x05, 0x96, 0x69)
    set_run_east_asia(r4, "楷体")
    doc.add_page_break()


def add_image(doc, path, caption):
    img_path = FIG_DIR / Path(path).name if not Path(path).is_absolute() else Path(path)
    if not img_path.exists():
        img_path = BASE / "docs" / path
    if not img_path.exists():
        doc.add_paragraph(f"[图片缺失: {path}]")
        return
    p = doc.add_paragraph()
    p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    p.add_run().add_picture(str(img_path), width=Cm(15))
    if caption:
        doc.add_paragraph(caption, style="FigCaption")


def collect_table(lines, start):
    rows = []
    i = start
    while i < len(lines) and "|" in lines[i]:
        cells = [c.strip() for c in lines[i].strip().strip("|").split("|")]
        if not re.match(r"^[-:\s|]+$", lines[i].strip()):
            rows.append(cells)
        i += 1
    return i, rows


def add_table(doc, rows):
    if not rows:
        return
    ncols = max(len(r) for r in rows)
    tbl = doc.add_table(rows=len(rows), cols=ncols)
    tbl.alignment = WD_TABLE_ALIGNMENT.CENTER
    tbl.style = "Table Grid"
    for ri, row in enumerate(rows):
        for ci, cell_text in enumerate(row):
            if ci >= ncols:
                continue
            cell = tbl.cell(ri, ci)
            cell.text = ""
            p = cell.paragraphs[0]
            _add_rich_text(p, cell_text)
            p.paragraph_format.space_after = Pt(2)
            p.paragraph_format.space_before = Pt(2)
            if ri == 0:
                shd = parse_xml(f'<w:shd {nsdecls("w")} w:fill="1A56DB" w:val="clear"/>')
                cell._tc.get_or_add_tcPr().append(shd)
                for run in p.runs:
                    run.font.color.rgb = RGBColor(0xFF, 0xFF, 0xFF)
                    run.font.bold = True; run.font.size = Pt(11)
    doc.add_paragraph("")


def add_list_item(doc, text, indent=0, ordered=False):
    prefix = "• " if not ordered else ""
    p = doc.add_paragraph()
    p.paragraph_format.left_indent = Cm(1.0 + indent * 0.8)
    p.paragraph_format.first_line_indent = Cm(-0.5)
    p.paragraph_format.space_after = Pt(3)
    p.paragraph_format.line_spacing = 1.5
    _add_rich_text(p, prefix + text)


def add_paragraph(doc, text):
    p = doc.add_paragraph()
    p.paragraph_format.first_line_indent = Cm(0.74)
    _add_rich_text(p, text)


def add_blockquote(doc, text):
    p = doc.add_paragraph()
    p.paragraph_format.left_indent = Cm(1.0)
    p.paragraph_format.space_before = Pt(6)
    p.paragraph_format.space_after = Pt(6)
    shd = parse_xml(f'<w:shd {nsdecls("w")} w:fill="F0F4FF" w:val="clear"/>')
    p.paragraph_format.element.get_or_add_pPr().append(shd)
    _add_rich_text(p, text)


def _add_rich_text(paragraph, text):
    for m in re.finditer(r"(\*\*(.+?)\*\*)|(\*(.+?)\*)|(`(.+?)`)|([^*`]+)", text):
        if m.group(2):
            run = paragraph.add_run(m.group(2)); run.bold = True
        elif m.group(4):
            run = paragraph.add_run(m.group(4)); run.italic = True
        elif m.group(6):
            run = paragraph.add_run(m.group(6))
            run.font.name = "Consolas"; run.font.size = Pt(10)
            run.font.color.rgb = RGBColor(0xC7, 0x25, 0x4E)
        elif m.group(7):
            paragraph.add_run(m.group(7))


def parse_and_render(doc, md_text):
    lines = md_text.split("\n")
    i = 0
    while i < len(lines):
        line = lines[i]
        if line.strip().startswith("```"):
            i += 1
            while i < len(lines) and not lines[i].strip().startswith("```"):
                i += 1
            i += 1
            continue
        if "|" in line and i + 1 < len(lines) and re.match(r"\s*\|[-:| ]+\|", lines[i + 1]):
            i, rows = collect_table(lines, i)
            add_table(doc, rows)
            continue
        m = re.match(r"^(#{1,4})\s+(.*)", line)
        if m:
            doc.add_heading(m.group(2), level=len(m.group(1)))
            i += 1; continue
        m = re.match(r"!\[([^\]]*)\]\(([^)]+)\)", line.strip())
        if m:
            add_image(doc, m.group(2), m.group(1))
            i += 1; continue
        if line.strip().startswith("> "):
            add_blockquote(doc, line.strip()[2:])
            i += 1; continue
        m = re.match(r"^(\s*)[-*]\s+(.*)", line)
        if m:
            add_list_item(doc, m.group(2), indent=len(m.group(1)) // 2)
            i += 1; continue
        m = re.match(r"^(\s*)\d+\.\s+(.*)", line)
        if m:
            add_list_item(doc, m.group(2), indent=len(m.group(1)) // 2, ordered=True)
            i += 1; continue
        if line.strip() == "" or line.strip() == "---":
            i += 1; continue
        add_paragraph(doc, line.strip())
        i += 1


if __name__ == "__main__":
    md_text = MD_PATH.read_text(encoding="utf-8")
    lines = md_text.split("\n")
    if lines and lines[0].startswith("# "):
        md_text = "\n".join(lines[1:])
    doc = create_document()
    add_cover_page(doc)
    parse_and_render(doc, md_text)
    doc.save(str(OUT_PATH))
    print(f"Done: {OUT_PATH}")