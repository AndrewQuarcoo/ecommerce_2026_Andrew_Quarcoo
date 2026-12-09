"""
docstyle.py — Ashesi-style Word formatting helpers shared by the report and
the agreement (python-docx).

The house style is taken from an Ashesi applied-project document
(SOAN 325 reference): Times New Roman 12 pt throughout, double-spaced and
justified body text, 1-inch margins, bold run-in section headings, an
all-capitals centred title page under the Ashesi crest, a table of contents
and list of figures with dot leaders, and APA references with a hanging
indent.

AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
"""
from docx import Document
from docx.enum.section import WD_SECTION
from docx.enum.table import WD_TABLE_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH, WD_BREAK, WD_LINE_SPACING, WD_TAB_ALIGNMENT, WD_TAB_LEADER
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Inches, Pt, RGBColor

FONT = 'Times New Roman'
BODY_PT = 12
TEXT_WIDTH_IN = 6.5          # Letter, 1-inch margins
HIGHLIGHT_TODO = 'yellow'    # anything the author must still fill in


# ── document setup ──────────────────────────────────────────────────────
def _set_font(style_or_run_font, name=FONT, size=None, bold=None, italic=None, color=None):
    f = style_or_run_font
    f.name = name
    rpr = f.element.get_or_add_rPr() if hasattr(f, 'element') else None
    if rpr is not None:
        fonts = rpr.find(qn('w:rFonts'))
        if fonts is None:
            fonts = OxmlElement('w:rFonts'); rpr.append(fonts)
        for a in ('w:ascii', 'w:hAnsi', 'w:eastAsia', 'w:cs'):
            fonts.set(qn(a), name)
    if size is not None: f.size = Pt(size)
    if bold is not None: f.bold = bold
    if italic is not None: f.italic = italic
    if color is not None: f.color.rgb = RGBColor.from_string(color)


def new_document(title, subject, author='Andrew Quarcoo'):
    doc = Document()
    sec = doc.sections[0]
    sec.page_width, sec.page_height = Inches(8.5), Inches(11)
    for side in ('left_margin', 'right_margin', 'top_margin', 'bottom_margin'):
        setattr(sec, side, Inches(1))
    sec.header_distance = sec.footer_distance = Inches(0.5)

    st = doc.styles
    normal = st['Normal']
    _set_font(normal.font, size=BODY_PT, color='000000')
    pf = normal.paragraph_format
    pf.line_spacing_rule = WD_LINE_SPACING.DOUBLE
    pf.space_before, pf.space_after = Pt(0), Pt(12)
    pf.alignment = WD_ALIGN_PARAGRAPH.JUSTIFY
    pf.widow_control = True

    # Headings keep Word's built-in styles (navigation pane, TOC field) in house type.
    for name, size, align, upper, before in (('Heading 1', 12, WD_ALIGN_PARAGRAPH.CENTER, True, 0),
                                             ('Heading 2', 12, WD_ALIGN_PARAGRAPH.LEFT, False, 12),
                                             ('Heading 3', 12, WD_ALIGN_PARAGRAPH.LEFT, False, 6)):
        h = st[name]
        _set_font(h.font, size=size, bold=True, italic=(name == 'Heading 3'), color='000000')
        h.font.all_caps = upper
        hp = h.paragraph_format
        hp.alignment = align
        hp.line_spacing_rule = WD_LINE_SPACING.DOUBLE
        hp.space_before, hp.space_after = Pt(before), Pt(0)
        hp.keep_with_next = True
        hp.page_break_before = (name == 'Heading 1')     # chapters start on a new page
        # Built-in heading themes add colour and a different font: strip them.
        rpr = h.element.get_or_add_rPr()
        for tag in ('w:color',):
            for el in rpr.findall(qn(tag)): rpr.remove(el)
        c = OxmlElement('w:color'); c.set(qn('w:val'), '000000'); rpr.append(c)

    cap = st['Caption']
    _set_font(cap.font, size=11, bold=False, italic=False, color='000000')
    cp = cap.paragraph_format
    cp.alignment = WD_ALIGN_PARAGRAPH.CENTER
    cp.line_spacing_rule = WD_LINE_SPACING.SINGLE
    cp.space_before, cp.space_after = Pt(4), Pt(14)

    # Separate caption styles so the List of Figures / List of Tables fields
    # (TOC \\t "Figure Caption,1") can collect each kind on its own.
    from docx.enum.style import WD_STYLE_TYPE
    for name in ('Figure Caption', 'Table Caption'):
        s = st.add_style(name, WD_STYLE_TYPE.PARAGRAPH)
        s.base_style = cap
        s.quick_style = True

    doc.core_properties.title = title
    doc.core_properties.subject = subject
    doc.core_properties.author = author
    doc.core_properties.last_modified_by = author
    return doc


# ── paragraphs ──────────────────────────────────────────────────────────
def para(doc, text='', *, align=None, bold=False, italic=False, size=None, spacing=None,
         after=None, before=None, keep_next=False, indent=None, first_line=None, style=None, upper=False):
    """A paragraph. **bold** and _italic_ spans and [[TODO]] (highlighted) are supported in text."""
    p = doc.add_paragraph(style=style)
    pf = p.paragraph_format
    if align is not None: pf.alignment = align
    if spacing == 'single': pf.line_spacing_rule = WD_LINE_SPACING.SINGLE
    elif spacing == '1.5': pf.line_spacing_rule = WD_LINE_SPACING.ONE_POINT_FIVE
    if after is not None: pf.space_after = Pt(after)
    if before is not None: pf.space_before = Pt(before)
    if keep_next: pf.keep_with_next = True
    if indent is not None: pf.left_indent = Inches(indent)
    if first_line is not None: pf.first_line_indent = Inches(first_line)
    rich(p, text.upper() if upper else text, bold=bold, italic=italic, size=size)
    return p


def rich(p, text, bold=False, italic=False, size=None, font=None):
    """Write text into p, honouring **bold**, _italic_ and [[highlighted TODO]] markers."""
    import re
    for tok in re.split(r'(\*\*.+?\*\*|\[\[.+?\]\]|(?<![\w/])_[^_]+?_(?![\w/]))', text):
        if not tok:
            continue
        b, i, todo = bold, italic, False
        if tok.startswith('**') and tok.endswith('**'): tok, b = tok[2:-2], True
        elif tok.startswith('[[') and tok.endswith(']]'): tok, todo, b = tok[2:-2], True, True
        elif len(tok) > 2 and tok[0] == '_' and tok[-1] == '_': tok, i = tok[1:-1], True
        r = p.add_run(tok)
        _set_font(r.font, name=font or FONT, size=size, bold=b, italic=i)
        if todo:
            hl = OxmlElement('w:highlight'); hl.set(qn('w:val'), HIGHLIGHT_TODO)
            r.font.element.get_or_add_rPr().append(hl)
    return p


def heading(doc, text, level):
    h = doc.add_heading('', level=level)
    rich(h, text, bold=True, italic=(level == 3))
    return h


def bullets(doc, items, *, numbered=False, spacing='1.5', level=0):
    style = 'List Number' if numbered else 'List Bullet'
    for it in items:
        p = doc.add_paragraph(style=style)
        pf = p.paragraph_format
        pf.alignment = WD_ALIGN_PARAGRAPH.LEFT
        pf.line_spacing_rule = WD_LINE_SPACING.ONE_POINT_FIVE if spacing == '1.5' else WD_LINE_SPACING.SINGLE
        pf.space_after = Pt(3)
        pf.left_indent = Inches(0.5 + 0.35 * level)
        rich(p, it)
    doc.paragraphs[-1].paragraph_format.space_after = Pt(12)


def code(doc, text, size=9):
    """Monospaced, shaded block for short code excerpts and URLs."""
    p = doc.add_paragraph()
    pf = p.paragraph_format
    pf.alignment = WD_ALIGN_PARAGRAPH.LEFT
    pf.line_spacing_rule = WD_LINE_SPACING.SINGLE
    pf.space_before, pf.space_after = Pt(2), Pt(12)
    pf.left_indent = Inches(0.25)
    shd = OxmlElement('w:shd'); shd.set(qn('w:val'), 'clear'); shd.set(qn('w:color'), 'auto'); shd.set(qn('w:fill'), 'F2F2F2')
    p._p.get_or_add_pPr().append(shd)
    for n, line in enumerate(text.split('\n')):
        r = p.add_run(line)
        _set_font(r.font, name='Courier New', size=size)
        if n < len(text.split('\n')) - 1:
            r.add_break()
    return p


def page_break(doc):
    doc.add_paragraph().add_run().add_break(WD_BREAK.PAGE)
    doc.paragraphs[-1].paragraph_format.space_after = Pt(0)


# ── fields (TOC, SEQ, PAGE) ─────────────────────────────────────────────
def _fld(run, kind):
    el = OxmlElement('w:fldChar'); el.set(qn('w:fldCharType'), kind)
    if kind == 'begin': el.set(qn('w:dirty'), 'false')
    run._r.append(el)


def _instr(run, text):
    el = OxmlElement('w:instrText'); el.set(qn('xml:space'), 'preserve'); el.text = f' {text} '
    run._r.append(el)


def simple_field(p, instr, cached, size=None):
    r = p.add_run(); _fld(r, 'begin')
    r = p.add_run(); _instr(r, instr)
    r = p.add_run(); _fld(r, 'separate')
    r = p.add_run(cached); _set_font(r.font, size=size)
    r = p.add_run(); _fld(r, 'end')


def toc_block(doc, instr, entries, *, level_indent=0.25):
    """
    A real Word TOC field whose cached result is the entries given
    [(text, page, level)], so it reads correctly as delivered (and in
    LibreOffice/PDF) and can still be refreshed in Word with F9.
    """
    if not entries:
        return
    for n, (text, page, level) in enumerate(entries):
        p = doc.add_paragraph()
        pf = p.paragraph_format
        pf.alignment = WD_ALIGN_PARAGRAPH.LEFT
        pf.line_spacing_rule = WD_LINE_SPACING.ONE_POINT_FIVE
        pf.space_after = Pt(6)
        pf.left_indent = Inches(level_indent * max(0, level - 1))
        pf.tab_stops.add_tab_stop(Inches(TEXT_WIDTH_IN), WD_TAB_ALIGNMENT.RIGHT, WD_TAB_LEADER.DOTS)
        if n == 0:
            r = p.add_run(); _fld(r, 'begin')
            r = p.add_run(); _instr(r, instr)
            r = p.add_run(); _fld(r, 'separate')
        rich(p, f'{text}\t{page}')
        if n == len(entries) - 1:
            r = p.add_run(); _fld(r, 'end')


def footer_page_numbers(section, fmt='decimal', start=1, show=True):
    """Centre page number in the footer; fmt 'lowerRoman' or 'decimal'."""
    section.footer.is_linked_to_previous = False
    sectPr = section._sectPr
    for el in sectPr.findall(qn('w:pgNumType')):
        sectPr.remove(el)
    pg = OxmlElement('w:pgNumType'); pg.set(qn('w:fmt'), fmt); pg.set(qn('w:start'), str(start))
    sectPr.append(pg)
    ft = section.footer
    p = ft.paragraphs[0] if ft.paragraphs else ft.add_paragraph()
    for r in list(p.runs):
        r._r.getparent().remove(r._r)
    p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    if show:
        simple_field(p, 'PAGE', '1', size=12)


def new_section(doc):
    return doc.add_section(WD_SECTION.NEW_PAGE)


def orient_section(doc, landscape):
    """Start a new page in landscape or portrait; page numbers carry on."""
    from docx.enum.section import WD_ORIENT
    sec = doc.add_section(WD_SECTION.NEW_PAGE)
    sec.orientation = WD_ORIENT.LANDSCAPE if landscape else WD_ORIENT.PORTRAIT
    long_, short = Inches(11), Inches(8.5)
    sec.page_width, sec.page_height = (long_, short) if landscape else (short, long_)
    for side in ('left_margin', 'right_margin', 'top_margin', 'bottom_margin'):
        setattr(sec, side, Inches(1))
    # add_section copies the previous section's settings, including a page
    # number restart; drop the restart so numbering carries on.
    for pg in sec._sectPr.findall(qn('w:pgNumType')):
        if pg.get(qn('w:start')) is not None:
            del pg.attrib[qn('w:start')]
    return sec


# ── figures and tables ──────────────────────────────────────────────────
def figure(doc, path, caption, number, *, max_w=TEXT_WIDTH_IN, max_h=7.6):
    from PIL import Image
    w, h = Image.open(path).size
    width = min(max_w, max_h * w / h)
    p = doc.add_paragraph()
    pf = p.paragraph_format
    pf.alignment = WD_ALIGN_PARAGRAPH.CENTER
    pf.line_spacing_rule = WD_LINE_SPACING.SINGLE
    pf.space_before, pf.space_after = Pt(6), Pt(0)
    pf.keep_with_next = True
    p.add_run().add_picture(str(path), width=Inches(width))
    c = doc.add_paragraph(style='Figure Caption')
    r = c.add_run(f'Figure {number}: '); _set_font(r.font, size=11, bold=True)
    rich(c, caption, size=11)
    return c


def _cell_shade(cell, fill):
    tcPr = cell._tc.get_or_add_tcPr()
    shd = OxmlElement('w:shd'); shd.set(qn('w:val'), 'clear'); shd.set(qn('w:color'), 'auto'); shd.set(qn('w:fill'), fill)
    tcPr.append(shd)


def fix_widths(t, widths):
    """Fixed layout with explicit grid and cell widths (Word and LibreOffice both obey this)."""
    t.autofit = False
    tblPr = t._tbl.tblPr
    for el in tblPr.findall(qn('w:tblLayout')):
        tblPr.remove(el)
    lay = OxmlElement('w:tblLayout'); lay.set(qn('w:type'), 'fixed'); tblPr.append(lay)
    for el in tblPr.findall(qn('w:tblW')):
        tblPr.remove(el)
    tw = OxmlElement('w:tblW'); tw.set(qn('w:w'), str(int(sum(widths) * 1440))); tw.set(qn('w:type'), 'dxa'); tblPr.append(tw)
    grid = t._tbl.tblGrid
    for gc, w in zip(grid.findall(qn('w:gridCol')), widths):
        gc.set(qn('w:w'), str(int(w * 1440)))
    for row in t.rows:
        for cell, w in zip(row.cells, widths):
            cell.width = Inches(w)


def keep_rows_together(t):
    for row in t.rows:
        trPr = row._tr.get_or_add_trPr()
        cs = OxmlElement('w:cantSplit'); cs.set(qn('w:val'), 'true'); trPr.append(cs)


def table(doc, header, rows, *, widths=None, size=10.5, caption=None, number=None, repeat_header=True):
    if caption:
        c = doc.add_paragraph(style='Table Caption')
        c.paragraph_format.space_before, c.paragraph_format.space_after = Pt(10), Pt(4)
        c.paragraph_format.keep_with_next = True
        r = c.add_run(f'Table {number}: '); _set_font(r.font, size=11, bold=True)
        rich(c, caption, size=11)
    t = doc.add_table(rows=1, cols=len(header))
    t.style = 'Table Grid'
    t.alignment = WD_TABLE_ALIGNMENT.CENTER
    for i, h in enumerate(header):
        cell = t.rows[0].cells[i]
        cell.text = ''
        rich(cell.paragraphs[0], h, bold=True, size=size)
        _cell_shade(cell, 'D9D9D9')
    if repeat_header:
        trPr = t.rows[0]._tr.get_or_add_trPr()
        th = OxmlElement('w:tblHeader'); th.set(qn('w:val'), 'true'); trPr.append(th)
    for row in rows:
        cells = t.add_row().cells
        for i, v in enumerate(row):
            cells[i].text = ''
            rich(cells[i].paragraphs[0], str(v), size=size)
    if widths:
        fix_widths(t, widths)
    for row in t.rows:
        for i, cell in enumerate(row.cells):
            for p in cell.paragraphs:
                pf = p.paragraph_format
                pf.line_spacing_rule = WD_LINE_SPACING.SINGLE
                pf.space_after = Pt(2)
                pf.alignment = WD_ALIGN_PARAGRAPH.LEFT
    # keep the following text from sitting flush under the table
    sp = doc.add_paragraph(); sp.paragraph_format.space_after = Pt(4)
    sp.paragraph_format.line_spacing_rule = WD_LINE_SPACING.SINGLE
    return t


def hanging(doc, text, indent=0.5):
    """APA reference entry."""
    p = doc.add_paragraph()
    pf = p.paragraph_format
    pf.left_indent = Inches(indent)
    pf.first_line_indent = Inches(-indent)
    pf.alignment = WD_ALIGN_PARAGRAPH.LEFT
    rich(p, text)
    return p
