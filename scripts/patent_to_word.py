#!/usr/bin/env python3
"""将专利技术交底书 Markdown 转为排版精美的 Word 文档"""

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
MD_PATH = BASE / "docs" / "专利技术交底书.md"
OUT_PATH = BASE / "docs" / "专利技术交底书.docx"
FIG_DIR = BASE / "docs" / "figures"

SVG_FONT_REPLACE = (
    'font-family="Microsoft YaHei, PingFang SC, sans-serif"',
    'font-family="Microsoft YaHei"',
)


def _ea(element, font_name):
    rpr = element.get_or_add_rPr()
    ea = rpr.find(qn("w:rFonts"))
    if ea is None:
        ea = parse_xml(f'<w:rFonts {nsdecls("w")} w:eastAsia="{font_name}"/>')
        rpr.append(ea)
    else:
        ea.set(qn("w:eastAsia"), font_name)


def set_east_asia_font(style, fn):
    _ea(style.element, fn)


def set_run_east_asia(run, fn):
    _ea(run._r, fn)


def create_document():
    doc = Document()
    s = doc.sections[0]
    s.page_width = Cm(21); s.page_height = Cm(29.7)
    s.top_margin = Cm(2.54); s.bottom_margin = Cm(2.54)
    s.left_margin = Cm(3.17); s.right_margin = Cm(3.17)
    styles = doc.styles
    n = styles["Normal"]
    n.font.name = "仿宋"; n.font.size = Pt(12)
    n.paragraph_format.line_spacing = 1.5; n.paragraph_format.space_after = Pt(6)
    set_east_asia_font(n, "仿宋")
    for name, font, size, bold, align in [
        ("Heading 1", "黑体", 22, True, WD_ALIGN_PARAGRAPH.CENTER),
        ("Heading 2", "黑体", 16, True, None),
        ("Heading 3", "黑体", 14, True, None),
        ("Heading 4", "楷体", 13, True, None),
    ]:
        st = styles[name]; st.font.name = font; st.font.size = Pt(size)
        st.font.bold = bold; st.font.color.rgb = RGBColor(0x1A, 0x1A, 0x2E)
        st.paragraph_format.space_before = Pt(12); st.paragraph_format.space_after = Pt(6)
        if align: st.paragraph_format.alignment = align
        set_east_asia_font(st, font)
    cap = styles.add_style("FigCaption", 1)
    cap.font.name = "楷体"; cap.font.size = Pt(10)
    cap.font.color.rgb = RGBColor(0x55, 0x55, 0x55)
    cap.paragraph_format.alignment = WD_ALIGN_PARAGRAPH.CENTER
    cap.paragraph_format.space_before = Pt(4); cap.paragraph_format.space_after = Pt(10)
    set_east_asia_font(cap, "楷体")
    return doc


def add_cover_page(doc):
    for _ in range(6): doc.add_paragraph("")
    p = doc.add_paragraph(); p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    r = p.add_run("专利技术交底书")
    r.font.name = "黑体"; r.font.size = Pt(36)
    r.font.color.rgb = RGBColor(0x1A, 0x1A, 0x2E); r.bold = True
    set_run_east_asia(r, "黑体")
    doc.add_paragraph("")
    p2 = doc.add_paragraph(); p2.alignment = WD_ALIGN_PARAGRAPH.CENTER
    r2 = p2.add_run("一种保障智能体长期无监督自主运行的端到端软件工程交付方法及系统")
    r2.font.name = "楷体"; r2.font.size = Pt(16)
    r2.font.color.rgb = RGBColor(0x44, 0x44, 0x66)
    set_run_east_asia(r2, "楷体")
    doc.add_paragraph("")
    p3 = doc.add_paragraph(); p3.alignment = WD_ALIGN_PARAGRAPH.CENTER
    p3.add_run("━" * 30).font.color.rgb = RGBColor(0xBB, 0xBB, 0xBB)
    for _ in range(3): doc.add_paragraph("")
    for label in ["发明人：（待填写）", "申请人：（待填写）", "联系方式：（待填写）"]:
        p = doc.add_paragraph(); p.alignment = WD_ALIGN_PARAGRAPH.CENTER
        r = p.add_run(label); r.font.name = "仿宋"; r.font.size = Pt(14)
        set_run_east_asia(r, "仿宋")
    doc.add_page_break()


def add_image(doc, path, caption):
    img_path = FIG_DIR / Path(path).name if not Path(path).is_absolute() else Path(path)
    if not img_path.exists(): img_path = BASE / "docs" / path
    if not img_path.exists():
        doc.add_paragraph(f"[图片缺失: {path}]"); return
    if img_path.suffix.lower() == ".svg":
        import cairosvg
        svg = img_path.read_text(encoding="utf-8")
        svg = svg.replace(SVG_FONT_REPLACE[0], SVG_FONT_REPLACE[1])
        stream = io.BytesIO(cairosvg.svg2png(bytestring=svg.encode("utf-8"), output_width=3200, dpi=300))
    else:
        stream = str(img_path)
    p = doc.add_paragraph(); p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    p.add_run().add_picture(stream, width=Cm(15))
    if caption: doc.add_paragraph(caption, style="FigCaption")


def _rich(paragraph, text):
    for m in re.finditer(r"(\*\*(.+?)\*\*)|(\*(.+?)\*)|(`(.+?)`)|([^*`]+)", text):
        if m.group(2): paragraph.add_run(m.group(2)).bold = True
        elif m.group(4): paragraph.add_run(m.group(4)).italic = True
        elif m.group(6):
            r = paragraph.add_run(m.group(6))
            r.font.name = "Consolas"; r.font.size = Pt(10)
            r.font.color.rgb = RGBColor(0xC7, 0x25, 0x4E)
        elif m.group(7): paragraph.add_run(m.group(7))


def collect_table(lines, start):
    rows, i = [], start
    while i < len(lines) and "|" in lines[i]:
        cells = [c.strip() for c in lines[i].strip().strip("|").split("|")]
        if not re.match(r"^[-:\s|]+$", lines[i].strip()): rows.append(cells)
        i += 1
    return i, rows


def add_table(doc, rows):
    if not rows: return
    nc = max(len(r) for r in rows)
    tbl = doc.add_table(rows=len(rows), cols=nc)
    tbl.alignment = WD_TABLE_ALIGNMENT.CENTER; tbl.style = "Table Grid"
    for ri, row in enumerate(rows):
        for ci, ct in enumerate(row):
            if ci >= nc: continue
            cell = tbl.cell(ri, ci); cell.text = ""
            p = cell.paragraphs[0]; _rich(p, ct)
            p.paragraph_format.space_after = Pt(2); p.paragraph_format.space_before = Pt(2)
            if ri == 0:
                parse_xml(f'<w:shd {nsdecls("w")} w:fill="1A1A2E" w:val="clear"/>')
                shd = parse_xml(f'<w:shd {nsdecls("w")} w:fill="1A1A2E" w:val="clear"/>')
                cell._tc.get_or_add_tcPr().append(shd)
                for run in p.runs:
                    run.font.color.rgb = RGBColor(0xFF, 0xFF, 0xFF)
                    run.font.bold = True; run.font.size = Pt(11)
    doc.add_paragraph("")


def parse_and_render(doc, md_text):
    lines = md_text.split("\n")
    i = 0
    while i < len(lines):
        line = lines[i]
        if line.strip().startswith("```"):
            i += 1
            while i < len(lines) and not lines[i].strip().startswith("```"): i += 1
            i += 1; continue
        if "|" in line and i+1 < len(lines) and re.match(r"\s*\|[-:| ]+\|", lines[i+1]):
            i, rows = collect_table(lines, i); add_table(doc, rows); continue
        m = re.match(r"^(#{1,4})\s+(.*)", line)
        if m: doc.add_heading(m.group(2), level=len(m.group(1))); i += 1; continue
        m = re.match(r"!\[([^\]]*)\]\(([^)]+)\)", line.strip())
        if m: add_image(doc, m.group(2), m.group(1)); i += 1; continue
        m = re.match(r"^(\s*)[-*]\s+(.*)", line)
        if m:
            p = doc.add_paragraph()
            p.paragraph_format.left_indent = Cm(1.0 + len(m.group(1))//2 * 0.8)
            p.paragraph_format.first_line_indent = Cm(-0.5)
            p.paragraph_format.space_after = Pt(3); p.paragraph_format.line_spacing = 1.5
            _rich(p, "• " + m.group(2)); i += 1; continue
        m = re.match(r"^(\s*)\d+\.\s+(.*)", line)
        if m:
            p = doc.add_paragraph()
            p.paragraph_format.left_indent = Cm(1.0 + len(m.group(1))//2 * 0.8)
            p.paragraph_format.first_line_indent = Cm(-0.5)
            p.paragraph_format.space_after = Pt(3); p.paragraph_format.line_spacing = 1.5
            _rich(p, m.group(2)); i += 1; continue
        if line.strip() == "" or line.strip() == "---": i += 1; continue
        p = doc.add_paragraph(); p.paragraph_format.first_line_indent = Cm(0.74)
        _rich(p, line.strip()); i += 1


if __name__ == "__main__":
    md = MD_PATH.read_text(encoding="utf-8")
    ls = md.split("\n")
    if ls and ls[0].startswith("# "): md = "\n".join(ls[1:])
    doc = create_document(); add_cover_page(doc)
    parse_and_render(doc, md)
    doc.save(str(OUT_PATH)); print(f"Done: {OUT_PATH}")
