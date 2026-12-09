"""
build_agreement.py — the agreement of functionalities between Studio Visio Ltd
and the student (CS442 final project, Task 1.1: "Owner / Contact Person must
sign at this point to serve as a contract of agreed functionalities").

    python3 docs/report/build_agreement.py      -> Studio_Visio_Agreement.docx

Printed on the Visio Studio letterhead for the Director to sign.

AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
"""
from pathlib import Path

from docx.enum.table import WD_TABLE_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH, WD_LINE_SPACING
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Inches, Pt

import docstyle as ds

HERE = Path(__file__).resolve().parent
OUT = HERE / 'Studio_Visio_Agreement.docx'

COMPANY = {
    'legal': 'Studio Visio Ltd',
    'trading': 'Visio Studio',
    'address': 'UNN House, near Agazu Homes, Community 25, Tema, Greater Accra, Ghana',
    'phone': '+233 20 158 8243',
    'email': 'visiostudioworks@gmail.com',
    'web': 'visiostudioworks.com',
    'tin': 'C0067244203',
    'director': 'Joshua Quarcoo',
}
STUDENT = {'name': 'Andrew Quarcoo', 'programme': 'B.Sc. Computer Science', 'course': 'CS442 E-Commerce',
           'faculty': 'David Sampah', 'school': 'Ashesi University'}
DATE = '9 December 2026'


def _no_borders(table):
    tblPr = table._tbl.tblPr
    b = OxmlElement('w:tblBorders')
    for side in ('top', 'left', 'bottom', 'right', 'insideH', 'insideV'):
        e = OxmlElement(f'w:{side}'); e.set(qn('w:val'), 'nil'); b.append(e)
    tblPr.append(b)


def _rule(p, size=12, color='000000', where='bottom'):
    pPr = p._p.get_or_add_pPr()
    bdr = OxmlElement('w:pBdr')
    e = OxmlElement(f'w:{where}'); e.set(qn('w:val'), 'single'); e.set(qn('w:sz'), str(size))
    e.set(qn('w:space'), '4'); e.set(qn('w:color'), color); bdr.append(e)
    pPr.append(bdr)


def letterhead(section):
    """Visio mark and company details in the header of every page."""
    hdr = section.header
    hdr.is_linked_to_previous = False
    t = hdr.add_table(rows=1, cols=2, width=Inches(6.5))
    _no_borders(t)
    ds.fix_widths(t, [1.2, 5.3])
    t.alignment = WD_TABLE_ALIGNMENT.CENTER
    left, right = t.rows[0].cells
    left.width, right.width = Inches(1.1), Inches(5.4)
    lp = left.paragraphs[0]
    lp.add_run().add_picture(str(HERE / 'assets' / 'visio-mark.png'), width=Inches(0.95))
    rp = right.paragraphs[0]
    rp.paragraph_format.alignment = WD_ALIGN_PARAGRAPH.RIGHT
    rp.paragraph_format.line_spacing_rule = WD_LINE_SPACING.SINGLE
    rp.paragraph_format.space_after = Pt(0)
    r = rp.add_run('VISIO STUDIO'); ds._set_font(r.font, name='Arial', size=17, bold=True)
    r.font.element.get_or_add_rPr()
    for line, size, bold in ((f"{COMPANY['legal']} · TIN {COMPANY['tin']}", 9, True),
                             (COMPANY['address'], 9, False),
                             (f"{COMPANY['phone']}  ·  {COMPANY['email']}  ·  {COMPANY['web']}", 9, False)):
        p = right.add_paragraph()
        p.paragraph_format.alignment = WD_ALIGN_PARAGRAPH.RIGHT
        p.paragraph_format.line_spacing_rule = WD_LINE_SPACING.SINGLE
        p.paragraph_format.space_after = Pt(0)
        r = p.add_run(line); ds._set_font(r.font, name='Arial', size=size, bold=bold)
    # remove the empty first paragraph python-docx leaves above the table
    first = hdr.paragraphs[0]
    rule = first
    rule.paragraph_format.space_after = Pt(0)
    hdr._element.remove(rule._p)
    hdr._element.append(rule._p)
    _rule(rule, size=12)
    rule.paragraph_format.line_spacing_rule = WD_LINE_SPACING.SINGLE


def footer(section):
    ft = section.footer
    p = ft.paragraphs[0]
    p.style.font.size = Pt(9)          # the PAGE/NUMPAGES results take the style's size
    p.style.font.name = ds.FONT
    p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    r = p.add_run('Studio Visio Ltd × Andrew Quarcoo · Agreement of functionalities · Page ')
    ds._set_font(r.font, size=9)
    ds.simple_field(p, 'PAGE', '1', size=9)
    r = p.add_run(' of '); ds._set_font(r.font, size=9)
    ds.simple_field(p, 'NUMPAGES', '3', size=9)


def clause(doc, number, title, body):
    p = ds.para(doc, f'**{number}. {title}**', align=WD_ALIGN_PARAGRAPH.LEFT, spacing='single', after=4, keep_next=True)
    if isinstance(body, str):
        ds.para(doc, body, spacing='single', after=9)
    else:
        for b in body:
            ds.para(doc, b, spacing='single', after=4, indent=0.3)
        doc.paragraphs[-1].paragraph_format.space_after = Pt(9)
    return p


FUNCTIONALITIES = [
    ('Storefront and catalogue', 'Home page, shop with search and filters by category, colour card of 30 colours in 6 collections, colour and product pages with finishes (Matt, Silk, Gloss) and tin sizes (1 L, 4 L, 20 L).'),
    ('AI wall visualiser', 'Customer uploads a photo of their wall, taps a wall and sees it in any colour on the card, with light and shadow kept. The photo is processed in the browser and never uploaded.'),
    ('Paint calculator', 'Wall sizes (less doors and windows) are turned into litres and the cheapest mix of 1, 4 and 20 L tins; the server always reprices.'),
    ('Design Studio colour matching', 'Signed-in customers describe a colour and may add a photo; staff reply with a match. Photos are private and stripped of location data.'),
    ('Accounts and cart', 'Registration (homeowner, interior designer, contractor, business), sign-in, guest cart kept at sign-in, profile, order history and receipts.'),
    ('Payment', 'Checkout for delivery or pickup, paid by Mobile Money or card through Paystack; an order is marked paid only after the server verifies it with Paystack.'),
    ('Order tracking', 'Paid → being mixed → ready → delivered, visible to the customer, with a WhatsApp link to the studio.'),
    ('Staff dashboard', 'Sales and top colours, order queue with printable mixing sheet and status updates, colour-match requests, customers, colours, products, categories, tin prices, finishes, delivery fee and contact settings.'),
    ('Security', 'Protections against the OWASP Top 10: CSRF tokens, prepared SQL statements, output escaping, rate limiting, staff-only pages, security headers, upload re-encoding, and a security log of sign-ins, payments and staff changes.'),
    ('Hosting and domain', 'Live on the Ashesi course server (169.239.251.102) and at https://paint.visiostudioworks.com, a subdomain of the business domain, over HTTPS.'),
]


def build():
    doc = ds.new_document('Agreement of functionalities: Studio Visio e-commerce platform',
                          'CS442 E-Commerce final project, Task 1.1')
    sec = doc.sections[0]
    sec.top_margin = Inches(1.55)
    sec.header_distance = Inches(0.4)
    letterhead(sec)
    footer(sec)

    ds.para(doc, '**AGREEMENT OF FUNCTIONALITIES**', align=WD_ALIGN_PARAGRAPH.CENTER, spacing='single', after=2, size=14)
    ds.para(doc, 'Studio Visio e-commerce platform (paint shop and Design Studio)', align=WD_ALIGN_PARAGRAPH.CENTER,
            spacing='single', after=14, italic=True)
    ds.para(doc, f'**Date:** {DATE}', align=WD_ALIGN_PARAGRAPH.LEFT, spacing='single', after=10)

    clause(doc, 1, 'Parties', [
        f"**{COMPANY['legal']}** (trading as {COMPANY['trading']}), a limited liability company incorporated in Ghana, "
        f"TIN {COMPANY['tin']}, of {COMPANY['address']} (the **Business**), represented by its Director, "
        f"**{COMPANY['director']}**; and",
        f"**{STUDENT['name']}**, {STUDENT['programme']} student at {STUDENT['school']}, taking {STUDENT['course']} "
        f"under {STUDENT['faculty']} (the **Student**).",
    ])
    clause(doc, 2, 'Purpose',
           'The Student is building an e-commerce application for the Business as the final project of '
           f"{STUDENT['course']}. This agreement records the functionalities the Business and the Student have agreed "
           'the application will provide, as the course requires the business owner or contact person to sign '
           'before the build is assessed.')
    clause(doc, 3, 'Business contact for the project', [
        f"Contact person: {COMPANY['director']}, Director",
        f"Phone / WhatsApp: {COMPANY['phone']}   ·   Email: {COMPANY['email']}",
        f"Business location: {COMPANY['address']}",
    ])
    clause(doc, 4, 'Agreed functionalities',
           'The application will provide the functionalities listed in the Schedule to this agreement. The Business '
           'confirms they reflect how it sells paint and serves homeowners, interior designers and contractors, '
           'and the Student will demonstrate each of them on the live site.')
    clause(doc, 5, 'Payments',
           'For the coursework, payments run in Paystack test mode: Mobile Money and card payments are demonstrated '
           'end to end but no real money moves. Taking real payments would need the Business’s own Paystack '
           'account, verified in its name, and a separate written go-ahead from the Director.')
    clause(doc, 6, 'Name, logo and domain',
           f"The Business allows the Student to use its name, logo and contact details in the application and the "
           f"project report, and to serve the application at paint.{COMPANY['web']}, a subdomain of its domain, for "
           'the duration of the course and its assessment. The Business may withdraw this permission in writing.')
    clause(doc, 7, 'Customer data',
           'Personal data entered on the site is handled in line with the Data Protection Act, 2012 (Act 843): it '
           'is used only to fulfil and support orders, is not sold or shared, and wall photos used in the '
           'visualiser never leave the customer’s device. Test and demonstration accounts use made-up details.')
    clause(doc, 8, 'Ownership and licences',
           'The source code remains the Student’s coursework. The Business receives a free, non-exclusive '
           'licence to use it. The visualiser uses third-party AI models under their own licences; one of them '
           '(SegFormer) is licensed for non-commercial use only, so a commercial launch would replace it.')
    clause(doc, 9, 'Academic integrity',
           'The Student declares the use of AI tools in the project report and in every source file, as the course '
           'requires. The Business is not responsible for the Student’s academic work.')
    clause(doc, 10, 'No charge, no warranty',
           'No fee is payable by either party. The application is coursework, provided as is; any production use '
           'after the course would be agreed separately.')

    # ── signatures ──
    ds.para(doc, '**Signed**', align=WD_ALIGN_PARAGRAPH.LEFT, spacing='single', before=8, after=10, keep_next=True)
    sig = doc.add_table(rows=1, cols=2)
    _no_borders(sig)
    ds.fix_widths(sig, [3.25, 3.25])
    ds.keep_rows_together(sig)
    sig.alignment = WD_TABLE_ALIGNMENT.CENTER
    blocks = [
        ('For the Business', COMPANY['director'], f"Director, {COMPANY['legal']}", True),
        ('Student', STUDENT['name'], f"{STUDENT['programme']}, {STUDENT['school']}", False),
    ]
    for cell, (who, name, role, stamp) in zip(sig.rows[0].cells, blocks):
        cell.width = Inches(3.25)
        p = cell.paragraphs[0]
        ds.rich(p, f'**{who}**', size=11)
        lines = [('Signature', ''), ('Name', name), ('Position', role), ('Date', '')]
        for label, value in lines:
            q = cell.add_paragraph()
            q.paragraph_format.space_before = Pt(16 if label in ('Signature', 'Date') else 6)
            q.paragraph_format.line_spacing_rule = WD_LINE_SPACING.SINGLE
            q.paragraph_format.alignment = WD_ALIGN_PARAGRAPH.LEFT
            ds.rich(q, f'{label}: ' + (value if value else '_' * 30), size=11)
        if stamp:
            q = cell.add_paragraph()
            q.paragraph_format.space_before = Pt(14)
            q.paragraph_format.line_spacing_rule = WD_LINE_SPACING.SINGLE
            ds.rich(q, '_Company stamp_', size=10)
    for row in sig.rows:
        for c in row.cells:
            for p in c.paragraphs:
                p.paragraph_format.space_after = Pt(2)
                p.paragraph_format.alignment = WD_ALIGN_PARAGRAPH.LEFT

    # ── schedule ──
    ds.page_break(doc)
    ds.para(doc, '**SCHEDULE: AGREED FUNCTIONALITIES**', align=WD_ALIGN_PARAGRAPH.CENTER, spacing='single', after=10)
    ds.para(doc, 'The Director initials each line to confirm it; the Student demonstrates it on the live site.',
            spacing='single', after=8, align=WD_ALIGN_PARAGRAPH.LEFT, italic=True)
    rows = [(str(i), f'**{name}**', desc, '') for i, (name, desc) in enumerate(FUNCTIONALITIES, 1)]
    t = ds.table(doc, ['#', 'Functionality', 'What it does', 'Initials'], rows, widths=[0.35, 1.55, 3.8, 0.8], size=10)
    ds.keep_rows_together(t)
    ds.para(doc, '**Live addresses:** https://paint.visiostudioworks.com  ·  http://169.239.251.102:442/~andrew.quarcoo/studiovisio/',
            spacing='single', after=4, align=WD_ALIGN_PARAGRAPH.LEFT, size=10)
    doc.save(OUT)
    return OUT


if __name__ == '__main__':
    print(build())
