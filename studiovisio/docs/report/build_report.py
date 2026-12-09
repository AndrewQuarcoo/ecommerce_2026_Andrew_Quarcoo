"""
build_report.py — the CS442 final project report for Studio Visio, in the
Ashesi document style, as .docx and .pdf.

    python3 docs/report/build_report.py

Builds, in docs/report/:
    Studio_Visio_Final_Project_Report.docx / .pdf
    Studio_Visio_Agreement.docx / .pdf            (via build_agreement.py)

Facts are read from the code rather than retyped, so the report and the site
cannot drift apart:
    AI percentages and per-page declarations   docs/report/ai_declaration.php (via PHP)
    demo logins                                 DEMO.md (git-ignored; so are the outputs)
    figures                                     docs/diagrams/*.png

The table of contents and list of figures are Word fields whose cached text
carries real page numbers: the document is rendered once with LibreOffice,
headings and captions are located in the PDF, and the document is built again
with those numbers (Word users can still press F9 to refresh them).

AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
"""
import json
import re
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

import fitz  # PyMuPDF
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.shared import Inches, Pt

import docstyle as ds
import build_agreement

HERE = Path(__file__).resolve().parent
APP = HERE.parent.parent
DIAG = APP / 'docs' / 'diagrams'
OUT_DOCX = HERE / 'Studio_Visio_Final_Project_Report.docx'
OUT_PDF = OUT_DOCX.with_suffix('.pdf')

TITLE = 'STUDIO VISIO: AN E-COMMERCE PLATFORM WITH AN IN-BROWSER AI WALL-PAINT VISUALISER'
DOMAIN = 'https://paint.visiostudioworks.com'
IP_URL = 'http://169.239.251.102:442/~andrew.quarcoo/studiovisio/'
GITHUB = 'https://github.com/AndrewQuarcoo/ecommerce_2026_Andrew_Quarcoo/tree/main/studiovisio'
SHORT = {
    'layers': 'Layered architecture', 'components': 'Component diagram', 'erd': 'Entity-relationship diagram (overview)',
    'erd-catalogue': 'ERD part 1: catalogue and prices', 'erd-orders-payments': 'ERD part 2: customers, cart, orders and payments',
    'erd-security': 'ERD part 3: requests, settings, rate limits and audit log', 'class': 'Class diagram',
    'usecase': 'Use-case diagram', 'userflow-customer': 'Customer user flow', 'userflow-staff': 'Staff user flow',
    'sitemap': 'Site map', 'state-order': 'Order status state machine', 'state-colour-request': 'Colour-match request state machine',
    'sequence-checkout-payment': 'Checkout and payment sequence', 'sequence-webhook': 'Paystack webhook sequence',
    'sequence-visualiser': 'Visualiser sequence', 'deployment': 'Deployment diagram', 'api-map': 'API map',
    'flowchart-pricing': 'Pricing algorithm flowchart',
    'validation-flow': 'Input validation in two layers',
}
LANDSCAPE_RATIO = 1.3     # wider than this goes on a landscape page
TEST_COUNTS = {'unit': 173, 'validation_js': 109, 'parity': 500, 'http': 210, 'worker': 13}


# ── facts from the code ─────────────────────────────────────────────────
def php_bin():
    for c in (shutil.which('php'), '/Applications/XAMPP/xamppfiles/bin/php', '/opt/homebrew/bin/php'):
        if c and Path(c).exists():
            return c
    sys.exit('PHP is needed to read docs/report/ai_declaration.php')


def ai_declaration():
    code = ('require "docs/report/ai_declaration.php";'
            '$p=[]; foreach (AI_DECLARATION_PAGES as $k=>$_) { $p[$k]=ai_declaration_for($k); }'
            'echo json_encode(["overall"=>AI_DECLARATION_OVERALL,"tool"=>AI_DECLARATION_TOOL,'
            '"common"=>AI_DECLARATION_COMMON,"pages"=>$p]);')
    out = subprocess.run([php_bin(), '-r', code], cwd=APP, capture_output=True, text=True, check=True).stdout
    return json.loads(out)


def demo_accounts():
    f = APP / 'DEMO.md'
    if not f.exists():
        return []
    rows = []
    for line in f.read_text().splitlines():
        m = re.match(r'\|\s*(Customer[^|]*|Staff[^|]*)\|\s*(\S+@\S+)\s*\|\s*(\S+)\s*\|\s*([^|]+)\|', line)
        if m:
            rows.append(tuple(x.strip() for x in m.groups()))
    return rows


def captions():
    caps = {}
    for line in (DIAG / 'README.md').read_text().splitlines():
        m = re.match(r'\|\s*`([^`]+)`\s*\|\s*(.+?)\s*\|\s*$', line)
        if m:
            caps[m.group(1)] = m.group(2).replace('`', '')
    return caps


# ── the document ────────────────────────────────────────────────────────
class Report:
    def __init__(self, pages=None):
        self.pages = pages or {}          # heading/caption text -> page label
        self.toc, self.figs, self.tabs = [], [], []
        self.fig_no = {}
        self.chapter = 0
        self.fig_in_ch = 0
        self.tab_in_ch = 0
        self.caps = captions()
        self.ai = ai_declaration()
        self.demo = demo_accounts()

    # numbering helpers
    def h1(self, doc, text):
        self.chapter += 1
        self.fig_in_ch = self.tab_in_ch = 0
        label = f'CHAPTER {self.chapter}: {text.upper()}'
        ds.heading(doc, label, 1)
        self.toc.append((f'Chapter {self.chapter}: {text}', label, 1))

    def h_front(self, doc, text, toc_text=None):
        ds.heading(doc, text.upper(), 1)
        self.toc.append((toc_text or text, text.upper(), 1))

    def h2(self, doc, text):
        ds.heading(doc, text, 2)
        self.toc.append((text, text, 2))

    def h3(self, doc, text):
        ds.heading(doc, text, 3)

    def fig(self, doc, name, caption=None):
        from PIL import Image
        self.fig_in_ch += 1
        num = f'{self.chapter}.{self.fig_in_ch}'
        cap = (caption or self.caps[name]).rstrip('.')
        w, h = Image.open(DIAG / f'{name}.png').size
        wide = w / h > LANDSCAPE_RATIO
        if wide:
            ds.orient_section(doc, landscape=True)
            ds.figure(doc, DIAG / f'{name}.png', cap, num, max_w=9.0, max_h=5.6)
            ds.orient_section(doc, landscape=False)
        else:
            ds.figure(doc, DIAG / f'{name}.png', cap, num)
        self.figs.append((f'Figure {num}: {SHORT.get(name, cap)}', f'Figure {num}:', 1))
        self.fig_no[name] = num
        return num

    def tab(self, doc, header, rows, caption, widths=None, size=10.5):
        self.tab_in_ch += 1
        num = f'{self.chapter}.{self.tab_in_ch}'
        ds.table(doc, header, rows, widths=widths, size=size, caption=caption, number=num)
        self.tabs.append((f'Table {num}: {caption}', f'Table {num}:', 1))
        return num

    def page_of(self, key):
        return self.pages.get(key, '0')

    def p(self, doc, text, **kw):
        return ds.para(doc, text, **kw)

    def pct(self, v):
        return '[[__ %]]' if v is None else f'{v}%'

    # ── build ──
    def build(self):
        doc = ds.new_document('Studio Visio: CS442 E-Commerce final project report',
                              'E-Commerce (CS442) Final Project, Ashesi University')
        self.title_pages(doc)
        sec = ds.new_section(doc)
        ds.footer_page_numbers(sec, 'lowerRoman', 1)
        self.front_matter(doc)
        sec = ds.new_section(doc)
        ds.footer_page_numbers(sec, 'decimal', 1)
        self.ch_introduction(doc)
        self.ch_business(doc)
        self.ch_design(doc)
        self.ch_implementation(doc)
        self.ch_security_ethics(doc)
        self.ch_testing(doc)
        self.ch_deployment(doc)
        self.ch_ai(doc)
        self.ch_conclusion(doc)
        self.references(doc)
        self.appendices(doc)
        return doc

    # ── title pages (no page numbers) ──
    def title_pages(self, doc):
        sec = doc.sections[0]
        ds.footer_page_numbers(sec, show=False)
        C = WD_ALIGN_PARAGRAPH.CENTER
        p = doc.add_paragraph(); p.alignment = C
        p.paragraph_format.space_before = Pt(36)
        p.add_run().add_picture(str(HERE / 'assets' / 'ashesi-logo.png'), width=Inches(2.0))
        for text, before in ((TITLE, 84), ('E-COMMERCE (CS442) FINAL PROJECT REPORT', 48),
                             ('B.Sc. Computer Science', 36), ('Andrew Quarcoo', 36), ('2026', 36)):
            ds.para(doc, text, align=C, before=before, after=0, spacing='single')
        ds.page_break(doc)
        for text, before, sp in (('E-COMMERCE (CS442) FINAL PROJECT REPORT', 72, 'single'),
                                 ('This project report was submitted to the Department of Computer Science and '
                                  'Information Systems, Ashesi University, in partial fulfilment of the requirements '
                                  'of the course E-Commerce (CS442).', 60, None),
                                 ('Andrew Quarcoo', 12, 'single'), ('Faculty: David Sampah', 12, 'single'),
                                 ('December 2026', 12, 'single')):
            ds.para(doc, text, align=C, before=before, after=12, spacing=sp)

    # ── front matter (roman) ──
    def front_matter(self, doc):
        ai = self.ai
        self.h_front(doc, 'Declaration')
        self.p(doc, 'I hereby declare that this project report is the result of my own work, with the exception of the '
                    'AI assistance declared below and in Chapter 8, and that no part of it has been presented for '
                    'another assessment.')
        self.p(doc, '**General AI declaration (Task 1.4).** '
                    f'Overall, {self.pct(ai["overall"])} of this project was generated or assisted by AI and '
                    f'{self.pct(None if ai["overall"] is None else 100 - ai["overall"])} was completed independently. '
                    f'The tool used was {ai["tool"]}. This estimate covers the application code, the deployment, the '
                    'diagrams and this report. The basis for the estimate, the parts AI assisted with and the parts I '
                    'did independently are set out page by page in Chapter 8.')
        ds.para(doc, 'Candidate’s signature: ______________________________', before=24, after=6,
                align=WD_ALIGN_PARAGRAPH.LEFT, spacing='single')
        ds.para(doc, 'Candidate’s name: Andrew Quarcoo', after=6, align=WD_ALIGN_PARAGRAPH.LEFT, spacing='single')
        ds.para(doc, 'Date: ______________________________', after=6, align=WD_ALIGN_PARAGRAPH.LEFT, spacing='single')

        self.h_front(doc, 'Abstract')
        self.p(doc, 'Studio Visio Ltd is a registered Ghanaian company in Tema whose Design Studio supplies paint mixed '
                    'to any colour for homeowners, interior designers and contractors, until now by phone and '
                    'WhatsApp. This '
                    'project delivers Studio Visio’s online shop: a PHP 8 and MySQL application, built without a '
                    'framework in a model–view–controller structure, that lets customers browse the colour '
                    'card, work out exactly how much paint a job needs, request colour matches, and pay by Mobile Money '
                    'or card through Paystack, while staff run orders, catalogue and prices from a dashboard.')
        self.p(doc, 'The distinctive feature is a wall visualiser: a customer photographs a room or a house, taps a '
                    'wall, and sees it repainted in any Studio Visio colour with the photo’s light and shadow '
                    'kept. The segmentation models (SlimSAM or EdgeTAM, guided by a SegFormer scene parser) run '
                    'entirely in the browser, so the photo never leaves the customer’s device and the business pays '
                    'nothing per use. The result is priced as the cheapest mix of 1, 4 and 20 litre tins, recomputed on '
                    'the server so the browser can never set a price.')
        self.p(doc, 'The report presents the business plan, the system design (ERD, UML class, component, deployment, '
                    'use-case, sequence and state diagrams, user flows and an API map), the implementation, the '
                    'security, ethical, social and political considerations, and the test results: '
                    f'{TEST_COUNTS["unit"]} unit checks, {TEST_COUNTS["parity"]} price-parity cases, '
                    f'{TEST_COUNTS["http"]} end-to-end checks run against the live site, and {TEST_COUNTS["worker"]} '
                    f'checks on the edge proxy. The shop is live at {DOMAIN} over HTTPS and on the course server at '
                    '169.239.251.102.')
        ds.para(doc, '_Keywords: e-commerce, Ghana, Mobile Money, Paystack, paint, image segmentation, in-browser AI, '
                     'PHP, MySQL, OWASP_', align=WD_ALIGN_PARAGRAPH.JUSTIFY, spacing='single')
        ds.page_break(doc)

        ds.para(doc, 'TABLE OF CONTENTS', align=WD_ALIGN_PARAGRAPH.CENTER, after=12)
        entries = [(t, self.page_of(k), lvl) for t, k, lvl in self._toc_plan()]
        ds.toc_block(doc, 'TOC \\o "1-2" \\h \\z \\u', entries)

        self.h_front(doc, 'List of Figures')
        ds.toc_block(doc, 'TOC \\h \\z \\t "Figure Caption,1"', [(t, self.page_of(k), 1) for t, k, _ in self._fig_plan()],
                     level_indent=0)
        self.h_front(doc, 'List of Tables')
        ds.toc_block(doc, 'TOC \\h \\z \\t "Table Caption,1"', [(t, self.page_of(k), 1) for t, k, _ in self._tab_plan()],
                     level_indent=0)

        self.h_front(doc, 'List of Abbreviations')
        abbr = [('AI', 'Artificial intelligence'), ('API', 'Application programming interface'),
                ('CSP', 'Content Security Policy'), ('CSRF', 'Cross-site request forgery'),
                ('DNS', 'Domain Name System'), ('ERD', 'Entity-relationship diagram'),
                ('GHS / GH₵', 'Ghana cedi'), ('HMAC', 'Hash-based message authentication code'),
                ('HSTS', 'HTTP Strict Transport Security'), ('HTTPS', 'Hypertext Transfer Protocol Secure'),
                ('IoU', 'Intersection over union (segmentation accuracy)'), ('JSON', 'JavaScript Object Notation'),
                ('MoMo', 'Mobile Money'), ('MVC', 'Model–view–controller'),
                ('ONNX', 'Open Neural Network Exchange'), ('OWASP', 'Open Worldwide Application Security Project'),
                ('PDO', 'PHP Data Objects'), ('SAM', 'Segment Anything Model'),
                ('SDLC', 'System development life cycle'), ('SQL', 'Structured Query Language'),
                ('TLS', 'Transport Layer Security'), ('UML', 'Unified Modeling Language'),
                ('WASM', 'WebAssembly'), ('XSS', 'Cross-site scripting')]
        ds.table(doc, ['Abbreviation', 'Meaning'], abbr, widths=[1.6, 4.9], size=11)

    # The TOC lists must have the same length on both passes, so they are
    # planned up front from the same calls the chapters make.
    def _toc_plan(self):
        return self._plan[0]

    def _fig_plan(self):
        return self._plan[1]

    def _tab_plan(self):
        return self._plan[2]

    # ── Chapter 1 ──
    def ch_introduction(self, doc):
        self.h1(doc, 'Introduction and Topic (Task 1.0)')
        self.h2(doc, '1.1 The Business')
        self.p(doc, 'Studio Visio Ltd (trading as Visio Studio) is a limited liability company incorporated in Ghana on '
                    '5 May 2026, TIN C0067244203, at UNN House, near Agazu Homes, Community 25, Tema, Greater Accra. '
                    'Its Design Studio supplies paint mixed to any colour, together with primers, testers and tools, to '
                    'three kinds of customer: homeowners repainting a room or a house, interior designers presenting a '
                    'colour scheme to a client, and contractors and painters finishing whole sites.')
        self.p(doc, 'Before this project the studio sold through phone calls and WhatsApp messages. A customer would '
                    'describe a colour, receive photos of paint chips, guess how much paint to buy, and pay by Mobile '
                    'Money transfer to a phone number. That works for regular trade customers who know the range, but it '
                    'loses homeowners who cannot picture a colour on their own wall, it makes over- and under-buying '
                    'common, and every order needs a staff member to answer messages.')
        self.h2(doc, '1.2 Project Topic and Business Objectives')
        self.p(doc, '**Topic:** Studio Visio, an online paint shop with an in-browser AI wall visualiser, for Studio Visio '
                    'Ltd’s Design Studio.')
        self.p(doc, 'The business objectives the application serves are to:')
        ds.bullets(doc, [
            'let customers **see a colour on their own wall** before they buy, so fewer orders are returned or remixed;',
            'tell customers **exactly how much paint to buy**, as the cheapest mix of 1, 4 and 20 L tins;',
            'take **payment online by Mobile Money or card**, so an order no longer depends on a manual transfer;',
            'give interior designers and contractors **colour matching** and **order tracking** without phone calls;',
            'give staff **one place** to run the order queue, the colour card, prices and delivery settings, and to see '
            'what sells.',
        ])
        self.h2(doc, '1.3 Owner and Contact Person')
        rows = [('Business', 'Studio Visio Ltd (Visio Studio)'),
                ('Contact person', 'Joshua Quarcoo, Director'),
                ('Phone / WhatsApp', '+233 20 158 8243'),
                ('Email', 'visiostudioworks@gmail.com'),
                ('Business location', 'UNN House, near Agazu Homes, Community 25, Tema, Greater Accra, Ghana'),
                ('Website', 'https://visiostudioworks.com (shop: https://paint.visiostudioworks.com)')]
        self.tab(doc, ['Item', 'Detail'], rows, 'Owner and contact details', widths=[1.8, 4.7], size=11)
        self.p(doc, 'The Director has reviewed the agreed functionalities and signs the agreement reproduced in '
                    'Appendix A, which serves as the contract of agreed functionalities required at Task 1.1.')
        self.h2(doc, '1.4 Structure of this Report')
        self.p(doc, 'Chapter 2 sets out the business plan (Task 1.1). Chapter 3 presents the system design and '
                    'architecture (Task 1.2). Chapter 4 describes the implementation, tools, libraries, APIs and payment '
                    'integration (Task 1.3). Chapter 5 covers security and the ethical, social and political issues the '
                    'brief asks for. Chapter 6 reports the testing, Chapter 7 the deployment, server address, domain and '
                    'access details, and Chapter 8 the AI declaration (Task 1.4).')

    # ── Chapter 2 ──
    def ch_business(self, doc):
        self.h1(doc, 'Business Plan (Task 1.1)')
        self.p(doc, 'The business model is described using the elements in Laudon and Traver (2021): value proposition, '
                    'revenue model, market opportunity (marketspace), competitive environment, competitive advantage, '
                    'market strategy, organisational development and management team.')
        self.h2(doc, '2.1 Customer Value Proposition')
        self.p(doc, 'Choosing paint is a decision made under uncertainty: a 2 cm chip under shop lighting says little '
                    'about a 4 m wall in Tema afternoon light, and few customers know how many litres a room needs. '
                    'Studio Visio’s proposition is **“see it on your wall, buy exactly what you need, pay the '
                    'way you already pay.”** For each segment that means:')
        rows = [('Homeowners', 'Try any colour on a photo of their own room or house; buy a 250 ml tester before '
                               'committing; know the right quantity; pay by Mobile Money; follow the order.'),
                ('Interior designers', 'Show a client their own room in the proposed scheme; get custom colour '
                                       'matches from a fabric or tile; reorder the exact code later.'),
                ('Contractors and painters', 'Enter site wall sizes and get litres and the cheapest tin mix; order '
                                             'for delivery or pickup; one invoice per order.'),
                ('Businesses', 'Match a shopfront or brand colour; pay by card or Mobile Money with an invoice number.')]
        self.tab(doc, ['Segment', 'What Studio Visio offers'], rows, 'Value proposition by customer segment',
                 widths=[1.7, 4.8])
        self.h2(doc, '2.2 Revenue Model')
        self.p(doc, 'Studio Visio uses a **sales revenue model**: it earns the margin on goods sold, with no '
                    'subscription or advertising. The visualiser and calculator are free to use and exist to convert '
                    'browsers into buyers. Revenue comes from:')
        ds.bullets(doc, [
            '**Tinted paint**, priced per tin size with a finish multiplier: for example Visio Interior Emulsion at '
            'GH₵ 85 (1 L), GH₵ 300 (4 L) and GH₵ 1,350 (20 L) in Matt, with Silk at ×1.15 and '
            'Gloss at ×1.30. Larger tins cost less per litre, which rewards buying the right quantity in one order.',
            '**Testers** (250 ml, GH₵ 35), a low-risk first purchase that often leads to a full order.',
            '**Primers, tools and accessories** (rollers, brushes, trays, tape, dust sheets) added to paint orders.',
            '**Delivery fees** (GH₵ 40 in Accra and Tema, free over GH₵ 1,500), with free pickup from the studio.',
        ])
        self.p(doc, 'Colour matching is offered free to signed-in customers as a lead generator for trade orders. '
                    'Payments are collected through Paystack, whose per-transaction fee is a cost of sale; all prices, '
                    'fees and the free-delivery threshold are editable by staff without code changes.')
        self.h2(doc, '2.3 Marketspace')
        self.p(doc, 'Studio Visio operates in the **business-to-consumer and business-to-business decorative paint '
                    'marketspace of Greater Accra**, with Tema as its base and delivery across Accra. Demand comes from '
                    'new building, which needs primers and exterior paint suited to the sun and rainy season, and from '
                    'repainting of homes, offices and shopfronts. Customers already shop and pay on their phones, and '
                    'Mobile Money is the everyday way to pay, which is why it is a first-class payment method here '
                    'rather than an afterthought.')
        self.h2(doc, '2.4 Main Competitors')
        rows = [('Paint manufacturers’ own outlets and distributors (e.g. Azar Paints, Neuce Paints)',
                 'Strong brands and wide distribution; sell their own ranges through dealers. Colour choice is mainly '
                 'by printed fan deck in store.'),
                ('International brands with digital tools (e.g. Dulux)',
                 'Offer colour-visualiser apps internationally, but tied to their own colour range and not linked to '
                 'a local shop that delivers in Accra and takes Mobile Money.'),
                ('Hardware dealers (e.g. Abossey Okai, Kaneshie, local hardware shops)',
                 'Convenient and often cheap; limited colour advice, no visualisation, quantities guessed.'),
                ('General marketplaces and social sellers (Jumia, Tonaton, Instagram/WhatsApp sellers)',
                 'Reach and convenience, but paint is a minor category with no tinting, matching or quantity advice.')]
        self.tab(doc, ['Competitor', 'Strengths and gaps'], rows, 'Competitive environment', widths=[2.3, 4.2])
        self.h2(doc, '2.5 Comparative Advantages')
        ds.bullets(doc, [
            '**Visualise on your own wall, privately.** The AI runs in the customer’s browser; the photo is never '
            'uploaded. Competitors either have no visualiser or one that is not connected to a local shop.',
            '**Exact quantities at the cheapest price.** The calculator turns wall sizes into litres and picks the '
            'cheapest mix of tin sizes, and the server reprices it so the customer always pays the database price.',
            '**Any colour, matched.** The Design Studio mixes to any colour on the card or to a customer’s sample.',
            '**Paid the Ghanaian way, verified properly.** Mobile Money and card through Paystack, with every payment '
            'confirmed server-to-server before an order is accepted.',
            '**Low running cost.** No per-use AI fees and no paid platform; the shop runs on modest hosting behind '
            'Cloudflare.',
        ])
        self.h2(doc, '2.6 Market Strategy')
        ds.bullets(doc, [
            '**Lead with the visualiser.** Before-and-after images of Accra houses on the home page and in social posts; '
            'a free try-on is a stronger hook than a price list.',
            '**Convert with testers.** A GH₵ 35 tester turns an online “maybe” into a first purchase.',
            '**Trade relationships.** Interior designers and contractors get colour matching, order tracking and '
            'quantity plans; the dashboard shows which customer types buy, to focus outreach.',
            '**WhatsApp stays.** Every order and page links to the studio’s WhatsApp, so existing customers keep '
            'the channel they trust while moving payment and tracking online.',
            '**Measure.** The dashboard reports sales, top colours, payment channel and customer type, so promotions '
            'can follow what actually sells.',
        ])
        self.h2(doc, '2.7 Organisational Structure')
        self.p(doc, 'Studio Visio is a small company. The online shop fits its existing structure rather than adding '
                    'layers: the Director is accountable for the business; the Design Studio handles colour matching, '
                    'tinting, order fulfilment and customer contact; and the e-commerce platform is developed and '
                    'maintained by the developer. Staff accounts on the dashboard map to these roles (staff can manage '
                    'orders, catalogue and settings; every change is recorded in the security log).')
        self.h2(doc, '2.8 Management Team')
        rows = [('Joshua Quarcoo', 'Director', 'Overall direction, supplier and trade relationships, pricing decisions, '
                                               'approval of the agreed functionalities.'),
                ('Design Studio staff', 'Colour and fulfilment', 'Colour matching, tinting, mixing sheets, order status '
                                                                 'updates, customer questions on WhatsApp.'),
                ('Andrew Quarcoo', 'Developer (student)', 'Design, build, deployment, security and testing of the '
                                                          'e-commerce platform.')]
        self.tab(doc, ['Name', 'Role', 'Responsibilities'], rows, 'Management team', widths=[1.6, 1.5, 3.4])
        self.h2(doc, '2.9 Contract of Agreed Functionalities')
        self.p(doc, 'As the brief requires, the owner signs at this point. The agreement, printed on the Visio Studio '
                    f'letterhead and signed by Joshua Quarcoo (Director) and Andrew Quarcoo (student), lists {len(build_agreement.FUNCTIONALITIES)} '
                    'agreed functionalities and is attached as Appendix A.')

    # ── Chapter 3 ──
    def ch_design(self, doc):
        self.h1(doc, 'System Development Life Cycle: Design and Architecture (Task 1.2)')
        self.h2(doc, '3.1 Development Approach')
        self.p(doc, 'The project followed an iterative life cycle (Sommerville, 2016). The visualiser carried the most '
                    'technical risk, so it was built first as a standalone prototype and measured on a set of test '
                    'photos before any shop code was written. The shop was then built in increments (catalogue, '
                    'cart, checkout and payment, staff dashboard, security hardening, deployment), each ending with '
                    'automated tests and a deployment to the live server.')
        rows = [('Requirements', 'Brief, interviews with the Director, the agreed functionalities (Appendix A).'),
                ('Prototype', 'Visualiser prototype; models compared on accuracy (IoU) and speed (Section 4.4).'),
                ('Design', 'Database schema, MVC layers, payment flow, security controls (this chapter).'),
                ('Build', 'PHP 8 + MySQL, vanilla JavaScript modules, CSS (Chapter 4).'),
                ('Test', 'Unit, price-parity and end-to-end tests, also run against the live site (Chapter 6).'),
                ('Deploy', 'Course server, then the HTTPS domain through a Cloudflare Worker (Chapter 7).')]
        self.tab(doc, ['Phase', 'Output'], rows, 'Life-cycle phases', widths=[1.5, 5.0])
        self.h2(doc, '3.2 Requirements')
        self.h3(doc, 'Functional requirements')
        ds.bullets(doc, [
            'Browse and search the catalogue and the colour card; view colour and product pages.',
            'Visualise colours on an uploaded wall photo; add the resulting plan to the cart.',
            'Calculate litres and tins from wall sizes; add the plan to the cart.',
            'Register, sign in and out, keep a guest cart at sign-in, edit profile.',
            'Check out for delivery or pickup and pay by Mobile Money or card; receive a receipt with invoice number.',
            'Track orders and colour-match requests; contact the studio on WhatsApp.',
            'Staff: dashboard; order queue, mixing sheet and status; colour-match replies; colours, collections, '
            'products, categories, tin prices, finishes and settings; customers; security log.',
        ])
        self.h3(doc, 'Non-functional requirements')
        ds.bullets(doc, [
            '**Security:** OWASP Top 10 controls; money decided only on the server; each payment recorded once.',
            '**Privacy:** wall photos processed on the device; colour-match photos private and stripped of GPS data.',
            '**Performance:** pages usable on mid-range phones; visualiser analysis in about 1–6 s depending on '
            'the device.',
            '**Maintainability:** no framework lock-in; clear layers; one test command per layer.',
            '**Availability:** live on a public address with HTTPS.',
        ])
        self.h2(doc, '3.3 Architecture Overview')
        self.p(doc, 'The application uses a layered model–view–controller architecture without a framework, '
                    'reusing the security-reviewed core of the course lab application. Each request enters through a '
                    '**view** (a page) or an **action** (a form or JSON endpoint). Actions call **controllers**, which '
                    'hold the business rules and validation; controllers call **models**, which contain only SQL and '
                    'extend a shared Database class built on PDO prepared statements. The **core** layer, loaded by '
                    'every request, provides the session, security headers, CSRF, rate limiting, audit logging, '
                    'pricing and the Paystack client.')
        self.fig(doc, 'layers')
        self.fig(doc, 'components')
        self.h2(doc, '3.4 Key Modules')
        rows = [('Catalogue', 'views/shop, product, colours, colour; CatalogueController; Catalogue model',
                 'Products, colours, collections, finishes, tin sizes and prices.'),
                ('Visualiser', 'views/visualiser; js/visualiser/* (engine, models, worker, page)',
                 'In-browser wall segmentation, recolouring and quantity plan.'),
                ('Calculator and pricing', 'views/calculator; js/pricing.js; core/pricing.php',
                 'Wall area, litres, cheapest tin mix; identical in browser and server.'),
                ('Accounts', 'views/login, register, account/*; CustomerController; Customer model',
                 'Registration, sign-in, profile, guest-cart merge.'),
                ('Cart', 'views/cart; actions/cart_*; CartController; Cart model',
                 'Cart lines, plan lines, prices read fresh on every view.'),
                ('Checkout and payment', 'views/checkout; actions/checkout_start, payment_callback, order_check, '
                                         'paystack_webhook; OrderController; Order model; core/paystack.php',
                 'Pending order, Paystack popup, server verification, paid exactly once.'),
                ('Design Studio', 'views/studio, account/requests; RequestController; ColourRequest model',
                 'Colour-match requests with private photos.'),
                ('Staff dashboard', 'views/admin/*; actions/admin/*',
                 'Orders, requests, catalogue, prices, settings, customers, security log.'),
                ('Security core', 'core/core.php, security.php, proxy.php',
                 'Headers, CSP, sessions, CSRF, throttling, audit log, trusted proxy.'),
                ('Edge proxy', 'deploy/worker (Cloudflare Worker)', 'HTTPS domain in front of the course server.')]
        self.tab(doc, ['Module', 'Main files', 'Responsibility'], rows, 'Modules and where they live',
                 widths=[1.3, 2.9, 2.3], size=9.5)
        self.h2(doc, '3.5 Data Design')
        self.p(doc, 'The database has sixteen tables, all prefixed sv_ because the host provides a single database '
                    'shared with the lab application. Prices are never stored in the cart: every cart read joins '
                    'today’s prices. Order lines, by contrast, are **snapshots** (name, colour, finish, size, unit '
                    'price) so a receipt never changes when the catalogue does. Payment references are UNIQUE, which '
                    'is what makes recording a payment idempotent.')
        self.fig(doc, 'erd')
        self.fig(doc, 'erd-catalogue')
        self.fig(doc, 'erd-orders-payments')
        self.fig(doc, 'erd-security')
        self.h2(doc, '3.6 Object Design')
        self.fig(doc, 'class')
        self.h2(doc, '3.7 Use Cases and User Flows')
        self.fig(doc, 'usecase')
        self.fig(doc, 'userflow-customer')
        self.fig(doc, 'userflow-staff')
        self.fig(doc, 'sitemap')
        self.h2(doc, '3.8 Behaviour: States and Sequences')
        self.p(doc, 'Orders move through a state machine enforced in code: staff can move a paid order forward, send a '
                    'ready order back for a remix, or cancel it, but never reopen a delivered or cancelled order, and '
                    'only a verified payment can take an order out of “pending”.')
        self.fig(doc, 'state-order')
        self.fig(doc, 'state-colour-request')
        self.fig(doc, 'sequence-checkout-payment')
        self.fig(doc, 'sequence-webhook')
        self.fig(doc, 'sequence-visualiser')
        self.h2(doc, '3.9 Deployment Architecture')
        self.fig(doc, 'deployment')

    # ── Chapter 4 ──
    def ch_implementation(self, doc):
        self.h1(doc, 'Hard Coding Implementation (Task 1.3)')
        self.h2(doc, '4.1 Tools, Languages and Frameworks')
        rows = [('Server language', 'PHP 8.3 (live), 8.2 (local)', 'No framework; MVC by convention, as in the lab app.'),
                ('Database', 'MySQL / MariaDB via PDO', 'Real prepared statements; InnoDB foreign keys and row locks.'),
                ('Front end', 'HTML, CSS, JavaScript (ES modules)', 'No front-end framework; one stylesheet.'),
                ('AI runtime', 'Transformers.js 4.3.2 (Hugging Face)', 'Runs ONNX models in the browser on WebGPU or WASM.'),
                ('Payments', 'Paystack Inline (v1) + REST API', 'Mobile Money and card; server-side verification.'),
                ('Edge', 'Cloudflare Workers + custom domain', 'HTTPS for paint.visiostudioworks.com.'),
                ('Web server', 'Apache 2.4 with mod_userdir, .htaccess', 'Course server, Ubuntu 24.04.'),
                ('Diagrams', 'PlantUML', 'Sources in docs/diagrams, rendered to PNG and SVG.'),
                ('Tooling', 'Git, Wrangler, Node.js (tests), python-docx (this report)', ''),
                ('AI assistant', 'Claude (Anthropic) via Claude Code', 'Declared in Chapter 8 and in every source file.')]
        self.tab(doc, ['Area', 'Technology', 'Notes'], rows, 'Technology stack', widths=[1.4, 2.4, 2.7])
        self.h2(doc, '4.2 Libraries, Components and External APIs')
        rows = [('Paystack Inline JS', 'js.paystack.co', 'Opens the payment popup (checkout page only, via CSP).'),
                ('Paystack Verify API', 'GET api.paystack.co/transaction/verify/{reference}',
                 'Server-to-server check that a reference succeeded, in GHS, for at least the order total.'),
                ('Paystack Webhook', 'POST /actions/paystack_webhook.php',
                 'charge.success events, accepted only with a valid HMAC-SHA512 signature, then re-verified.'),
                ('Transformers.js', 'cdn.jsdelivr.net (pinned 4.3.2)', 'Loads and runs the models in a Web Worker.'),
                ('SlimSAM-77 / EdgeTAM', 'Hugging Face model hub', 'Segment the tapped wall (Segment Anything family).'),
                ('SegFormer-b0 (ADE20K)', 'Hugging Face model hub', 'Labels each pixel (wall, window, door, sky...).'),
                ('PHP GD', 'built in', 'Re-encodes uploaded photos (strips EXIF and hidden payloads).'),
                ('Google Fonts', 'fonts.googleapis.com', 'Inter typeface.'),
                ('WhatsApp click-to-chat', 'wa.me', 'Pre-filled messages to the studio from orders and pages.')]
        self.tab(doc, ['Component / API', 'Where', 'Use'], rows, 'Libraries and external APIs', widths=[1.6, 2.3, 2.6],
                 size=10)
        self.fig(doc, 'api-map')
        self.h2(doc, '4.3 Payment Implementation')
        self.p(doc, 'The brief requires a variety of payment forms, at least Mobile Money and card. Both are provided '
                    'through Paystack, which supports Ghanaian Mobile Money networks and cards in one popup. The '
                    'implementation is built so that **the browser never decides that an order is paid**:')
        ds.bullets(doc, [
            '**Pay** posts the checkout form to checkout_start.php. The server prices the cart from the database, '
            'writes a pending order with its own reference and a snapshot of the lines, and returns the amount. The '
            'page never sets the amount.',
            'Paystack’s popup charges that reference by Mobile Money or card.',
            'The order is marked paid only after Paystack’s API, called from the server with the secret key, '
            'confirms the reference succeeded in GHS for at least the order total (OrderController::settle).',
            'Three routes lead there: the browser callback, the signed webhook, and a re-check when the customer '
            'reopens checkout or presses **Check payment**. The re-check recovers a Mobile Money approval that '
            'arrives after the popup closed.',
            'Order::markPaid locks the order row (SELECT … FOR UPDATE) and sv_payments.reference is UNIQUE, so '
            'the callback and the webhook arriving together record one payment. The cart is emptied only if it has '
            'not changed since checkout.',
        ], numbered=True)
        self.p(doc, 'For the coursework Paystack runs in test mode: Mobile Money uses Paystack’s test number and '
                    'card payments use Paystack’s published test card, so the whole flow is demonstrated without '
                    'real money. Going live needs only Studio Visio’s own verified Paystack keys.')
        self.h2(doc, '4.4 The AI Wall Visualiser')
        self.p(doc, 'The visualiser was built first as a prototype and measured on a ground-truth set of wall outlines '
                    'before it was moved into the shop. When a photo is opened, a Web Worker runs two models: a '
                    '**segmenter** from the Segment Anything family (Kirillov et al., 2023) that proposes outlines '
                    'around a tapped point, and a **scene parser**, SegFormer-b0 trained on ADE20K (Xie et al., 2021; '
                    'Zhou et al., 2017), that labels every pixel. On a tap, the engine picks the outline that is '
                    'really wall, removes objects of a different colour (windows, trim, roofs) while keeping stains and '
                    'texture, and repaints in linear light as paint colour multiplied by the photo’s light, so '
                    'shadows and sun stay. Silk and Gloss keep the photo’s highlights; the finish changes the look '
                    'as well as the price.')
        rows = [('SlimSAM-77', '0.827 (GPU) / 0.830 (CPU)', '1.1 s GPU · 4.6 s CPU', 'Ships where WebGPU works'),
                ('EdgeTAM', '0.773 (GPU) / 0.815 (CPU)', '0.5 s GPU · 1.2 s CPU', 'Ships on CPU-only devices')]
        self.tab(doc, ['Segmenter', 'Mean IoU', 'Photo analysis time', 'Decision'], rows,
                 'Segmenters measured on the evaluation set (prototype, test laptop)', widths=[1.3, 1.9, 1.7, 1.6])
        self.p(doc, 'SlimSAM (Chen et al., 2024) is used wherever WebGPU is available; on CPU-only devices EdgeTAM '
                    '(Zhou et al., 2025) is within 0.015 IoU at about a third of the time. Because everything runs in '
                    'the browser, there is no server-side AI cost and the customer’s photo never leaves the '
                    'device. The visualiser page is cross-origin isolated so the models can use every CPU core, which '
                    'browsers allow only over HTTPS: serving the shop on its HTTPS domain therefore also makes the '
                    'visualiser faster.')
        self.h2(doc, '4.5 Quantity and Pricing Algorithm')
        self.p(doc, 'Paintable area is wall width times height less doors (1.9 m²) and windows (1.5 m²). '
                    'Litres are area times coats divided by the product’s coverage per litre. The tin mix is an '
                    'unbounded knapsack over the tin sizes on sale that finds the cheapest combination holding at least '
                    'the litres needed; for example 17 L is four 4 L tins and one 1 L tin (GH₵ 1,285), while 19 L '
                    'is one 20 L tin (GH₵ 1,350). The same function exists in JavaScript (for instant prices) and '
                    'in PHP (the one that counts), and a test compares them on 500 random cases.')
        self.fig(doc, 'flowchart-pricing')
        self.h2(doc, '4.6 Programming Languages and Code Organisation')
        code = ('index.php                 home\n'
                'views/                    pages; layout/ shared partials; admin/ staff pages\n'
                'actions/                  form and JSON endpoints; admin/ staff only\n'
                'controllers/              rules and validation\n'
                'classes/                  models (SQL only)\n'
                'core/                     session, headers, CSRF, throttling, audit, pricing,\n'
                '                          Paystack client, trusted proxy, AI declaration\n'
                'js/                       app, product, calculator, checkout, pricing,\n'
                '                          visualiser/ (engine, models, worker, page)\n'
                'database/studiovisio.sql  schema and starter catalogue\n'
                'tests/                    unit.php, parity.mjs, http_test.php\n'
                'deploy/worker/            Cloudflare Worker for the HTTPS domain\n'
                'docs/                     diagrams and this report')
        ds.code(doc, code)
        self.h2(doc, '4.7 Database Implementation')
        self.p(doc, 'The schema is created by tools/install.php from database/studiovisio.sql, which also loads the '
                    'starter catalogue: 5 categories, 10 products, 3 finishes, 3 tin sizes, and 30 colours in 6 '
                    'collections named for Ghanaian references (laterite reds, kente gold, Aburi fern, indigo dye). '
                    'Foreign keys use RESTRICT where deleting would lose history (a customer with orders) and CASCADE '
                    'where children are meaningless alone (order lines). The SQL file is submitted with the source.')

    # ── Chapter 5 ──
    def ch_security_ethics(self, doc):
        self.h1(doc, 'Security, Ethical, Social and Political Issues')
        self.h2(doc, '5.1 Security')
        self.p(doc, 'Security was designed against the OWASP Top 10 (OWASP Foundation, 2021). Every control marked '
                    '“tested” is exercised by the end-to-end suite, which also runs against the live site.')
        rows = [('A01 Access control', 'Login/staff guards on every page and action; role re-read from the database on '
                                       'every request; owner in every customer query; CSRF tokens on every POST.'),
                ('A02 Cryptography', 'bcrypt passwords; HTTPS with Secure cookies and HSTS on the domain; secrets '
                                     'git-ignored and closed to the web.'),
                ('A03 Injection', 'PDO prepared statements everywhere; output escaping; strict Content-Security-Policy '
                                  '(script-src ’self’).'),
                ('A04 Insecure design', 'Server-side pricing; amount and currency verified with Paystack; paid exactly '
                                        'once; forward-only order states; rate limits on sign-in, registration, cart, '
                                        'checkout and payment checks.'),
                ('A05 Misconfiguration', 'Security headers on every response; errors logged, never shown; scripts '
                                         'cannot run in images/.'),
                ('A06 Components', 'No PHP dependencies; Transformers.js version pinned.'),
                ('A07 Authentication', 'Password rules; uniform sign-in errors; lock-out after 5 failures; session id '
                                       'regenerated; idle time-outs (2 h customers, 30 min staff).'),
                ('A08 Integrity', 'Webhook HMAC-SHA512 signature, then re-verification; uploads re-encoded with GD.'),
                ('A09 Logging', 'Security log of sign-ins, blocks, payments, mismatches, rejected webhooks and every '
                                'staff change with its values.'),
                ('A10 SSRF', 'Outgoing requests only to the fixed Paystack API host, with TLS verification.')]
        self.tab(doc, ['OWASP 2021', 'Controls in Studio Visio'], rows, 'Security controls mapped to the OWASP Top 10',
                 widths=[1.5, 5.0], size=10)
        self.p(doc, 'Putting the shop behind a Cloudflare Worker raised one new risk: every request now reaches the '
                    'server from a Cloudflare address, so per-IP rate limits would treat all visitors as one. The Worker '
                    'therefore forwards the visitor’s IP with a 64-character shared secret, and the application '
                    'believes the forwarded IP only when the secret matches; without it the header is ignored, so it '
                    'cannot be forged to dodge the limits.')
        self.h2(doc, '5.2 Input Validation')
        self.p(doc, 'Anything a browser checks can be bypassed: a request can be sent with a modified page, a script or a '
                    'tool such as curl. Validation is therefore done **on the server for every input**, and repeated in '
                    'the browser only so that people see a problem as they type. Both sides use the same rules '
                    '(core/validate.php and js/validate.js), and a shared file of 107 test cases is run against both, so '
                    'they cannot drift apart.')
        ds.bullets(doc, [
            '**Blank-looking input is empty.** Before any rule is applied, text is normalised: invisible characters '
            '(zero-width spaces, joiners, byte-order marks) are removed, every kind of space (non-breaking, '
            'ideographic, em, tab) becomes an ordinary space, runs of spaces collapse and the ends are trimmed. A '
            'name typed as spaces, or as non-breaking or zero-width spaces, is therefore flagged as missing, both in '
            'the browser and on the server.',
            '**Real names, places and descriptions.** Names must be letters (in any script) with spaces, hyphens, '
            'apostrophes or full stops between them and at least two letters, so “12345”, “!!!” '
            'and markup are refused. Towns and addresses need letters, company and product names need letters or '
            'digits, and a colour-match request must actually describe a colour.',
            '**Types are checked, not cast.** An array where a name is expected is refused rather than stored as '
            '“Array”; quantities and ids must be plain digits (“5abc” and “1e3” are '
            'refused); prices must be plain amounts; the visualiser’s JSON is type-checked value by value.',
            '**Unsafe text is refused.** Broken UTF-8 and control characters (NUL bytes, terminal escape codes, '
            'right-to-left overrides used to disguise text) are rejected, and every field has a maximum length '
            'matching its database column, so long input is refused politely instead of failing in MySQL.',
            '**Passwords** are kept exactly as typed but must have 8 or more characters with a letter and a digit, '
            'and at most 72 bytes, because bcrypt silently ignores anything longer.',
            '**All or nothing.** A staff form is validated completely before anything is written, so one bad value '
            'never leaves settings half-changed.',
        ])
        self.fig(doc, 'validation-flow')
        self.h2(doc, '5.3 Ethical Issues')
        ds.bullets(doc, [
            '**Privacy by design.** Wall photos are processed on the customer’s device and never uploaded. '
            'Colour-match photos are visible only to the customer and staff, and their GPS location data is removed, '
            'since a phone photo of a wall can reveal where someone lives.',
            '**Honest pricing.** The price shown is the price charged; quantities are worked out to the cheapest mix '
            'rather than the largest tin, even though larger tins earn more.',
            '**Honest visualisation.** The visualiser is presented as a guide: pages say colours on screen are a guide '
            'and recommend a tester before painting.',
            '**AI transparency.** AI use in building the shop is declared in this report, page by page, and in every source file '
            '(Chapter 8), and the model licences are respected: SegFormer’s non-commercial licence suits this '
            'coursework, and a commercial launch would replace it.',
            '**Data minimisation.** Only the details needed to deliver an order are collected; rate-limit records '
            'store hashes rather than emails or IP addresses.',
        ])
        self.h2(doc, '5.4 Social Issues')
        ds.bullets(doc, [
            '**Inclusion through Mobile Money.** Many customers do not have or use cards; Mobile Money makes online '
            'payment available to them.',
            '**Mobile-first and low data.** Pages are light and responsive; the AI models download once and are cached, '
            'and on phones without a GPU the faster CPU model is chosen automatically.',
            '**Keeping the human channel.** WhatsApp and phone remain available on every page and order, so customers '
            'who prefer to talk are not excluded.',
            '**Local relevance.** Colours, products (exterior paint for sun and rain) and sample photos of Accra houses '
            'reflect where customers live.',
            '**Local work.** Online orders feed the studio’s own mixing and delivery rather than replacing them.',
        ])
        self.h2(doc, '5.5 Political and Legal Issues')
        ds.bullets(doc, [
            '**Data protection.** Personal data is handled in line with the Data Protection Act, 2012 (Act 843): '
            'collected for a stated purpose, secured, not sold or shared, and limited to what orders need.',
            '**Electronic transactions.** Online contracts, receipts and records follow the Electronic Transactions '
            'Act, 2008 (Act 772); each paid order has an invoice number and a receipt the customer can reopen.',
            '**Payments regulation.** Card and Mobile Money details are handled only by Paystack, a licensed payment '
            'service provider, in line with the Payment Systems and Services Act, 2019 (Act 987); the shop never sees '
            'card numbers or Mobile Money PINs.',
            '**Cybersecurity.** The security controls and logging support the duties of the Cybersecurity Act, 2020 '
            '(Act 1038).',
            '**Taxes and pricing.** Prices are in Ghana cedis; tax treatment (VAT and levies) would be configured with '
            'the business’s accountant before live trading.',
            '**Platform dependence.** Payments depend on Paystack and the domain on Cloudflare; the code avoids '
            'lock-in (plain PHP, standard SQL) so either could be replaced.',
        ])

    # ── Chapter 6 ──
    def ch_testing(self, doc):
        self.h1(doc, 'Testing')
        self.p(doc, 'Testing was automated at each layer and run against both a local copy and the live site. The '
                    'end-to-end suite drives the site as a browser would (cookies, CSRF tokens, forms and JSON '
                    'endpoints), checks the database afterwards, and deletes everything it created.')
        rows = [('tests/unit.php', str(TEST_COUNTS['unit']), 'Pricing, tin mix, delivery fee, helpers, escaping, '
                                                              'trusted-proxy rules, the 107 shared validation cases and '
                                                              'strict reading of input.', 'All pass'),
                ('tests/validate.test.mjs', str(TEST_COUNTS['validation_js']), 'The browser\u2019s validation gives the '
                                                                             'same verdict as the server\u2019s on the '
                                                                             'shared cases.', 'All pass'),
                ('tests/parity.mjs', f'{TEST_COUNTS["parity"]} cases', 'Browser and server compute identical prices.',
                 'All agree'),
                ('tests/http_test.php', str(TEST_COUNTS['http']), 'Every flow end to end, payments, CSRF, access '
                                                                   'control, uploads, headers, logging, and hostile '
                                                                   'input sent with the browser bypassed.', 'All pass on '
                                                                   'both live URLs'),
                ('deploy/worker tests', str(TEST_COUNTS['worker']), 'HTTPS redirect, path mapping, header forging, '
                                                                     'retries, caching, cookies.', 'All pass')]
        self.tab(doc, ['Suite', 'Checks', 'What it covers', 'Result'], rows, 'Automated test results',
                 widths=[1.6, 0.9, 2.8, 1.2], size=10)
        self.p(doc, 'Examples of what the end-to-end suite proves: a forged or another customer’s Paystack reference '
                    'is never accepted; an unpaid reference is refused by Paystack’s test API; a payment is recorded '
                    'once even when the callback and webhook race; a PHP file renamed .png is refused; a JPEG with GPS '
                    'data and an appended script is stored clean; a demoted staff member loses the dashboard on the next '
                    'request; and a delivered order cannot be moved back.')
        self.p(doc, 'A dedicated section of the end-to-end suite sends input **straight to the server, with the '
                    'browser\u2019s checks bypassed**, as an attacker or a broken client would: names made of spaces, '
                    'non-breaking spaces, zero-width spaces, digits, punctuation, markup, NUL bytes, right-to-left '
                    'overrides and broken UTF-8; arrays in place of text; blank addresses and towns at checkout; '
                    'quantities such as \u201c5abc\u201d and \u201c1e3\u201d; wrong-typed visualiser JSON; over-long '
                    'staff descriptions; and half-valid staff forms. Each must be refused with nothing stored, valid '
                    'input must be stored cleaned (\u201c  Kwesi \u00a0 Appiah \u201d becomes \u201cKwesi Appiah\u201d), '
                    'and no request may produce a server error. In a real browser, the same blank and junk values are '
                    'stopped before the form is sent, with a message under each field.')
        self.p(doc, 'Testing also found and fixed real defects during this phase. A permissions change on the server had '
                    'left the upload folders unwritable, so colour-match photos failed on the live site (fixed by setting '
                    'the folders writable for the web server with the sticky bit). Order statuses could be moved '
                    'backwards, and the re-check on opening checkout was not rate-limited. A validation audit found that '
                    'names of non-breaking or zero-width spaces were accepted (PHP\u2019s trim() removes only ASCII '
                    'spaces), arrays were stored as \u201cArray\u201d, \u201c5abc\u201d was read as 5, over-long '
                    'descriptions caused database errors, and passwords over 72 bytes were silently truncated by bcrypt. '
                    'Each now has a test.')
        self.p(doc, 'Manual checks in Chrome covered what scripts cannot judge: the visualiser finding three walls in a '
                    'room, its plan reaching the cart at the same prices, a guest cart surviving registration, a Mobile '
                    'Money test payment recovered after its popup closed, and a card test payment going straight to the '
                    'receipt.')

    # ── Chapter 7 ──
    def ch_deployment(self, doc):
        self.h1(doc, 'Deployment, Server Address and Access')
        self.h2(doc, '7.1 Live Addresses')
        rows = [('Domain (HTTPS)', DOMAIN),
                ('Server IP address', '169.239.251.102 (Apache on port 442)'),
                ('Direct URL', IP_URL),
                ('Staff dashboard', f'{DOMAIN}/views/admin/index.php'),
                ('Source code', GITHUB),
                ('SQL file', 'database/studiovisio.sql in the source code'),
                ('Video demonstration', '[[Link to be added]]')]
        self.tab(doc, ['Item', 'Address'], rows, 'Server, domain and submission links', widths=[1.8, 4.7], size=10.5)
        self.h2(doc, '7.2 Hosting and the Domain')
        self.p(doc, 'The application runs on the Ashesi course server (Ubuntu 24.04, Apache 2.4, PHP 8.3, MySQL) in the '
                    'student’s web space. That server has no domain or TLS and serves the app under a user '
                    'directory on port 442. To give the shop a domain that reflects the business, as the brief invites, '
                    'a subdomain of the company’s own domain, **paint.visiostudioworks.com**, was created on '
                    'Cloudflare and attached to a Cloudflare Worker. The Worker serves the domain over HTTPS, maps '
                    'each path to the app on the course server, redirects HTTP to HTTPS, refuses path tricks, rewrites '
                    'redirects, caches only static files, and forwards the visitor’s IP with a shared secret.')
        self.p(doc, 'Deployment is one command (tools/deploy.sh), which packs the app without secrets, copies it over '
                    'SSH, installs the schema if needed and fixes folder permissions; --worker also deploys the Worker '
                    'and --proxy-secret creates a new shared secret directly on the server and in Cloudflare, so it is '
                    'never stored on the developer’s machine.')
        self.h2(doc, '7.3 Admin Login and How to Register an Admin')
        if self.demo:
            rows = [(r[0], r[1], r[2]) for r in self.demo]
            self.tab(doc, ['Account', 'Email', 'Password'], rows, 'Demonstration accounts', widths=[2.2, 2.4, 1.9],
                     size=10.5)
        else:
            self.p(doc, '[[Demonstration account details to be added]]')
        self.p(doc, 'Any visitor can register a customer account. To make an account staff, register it on the site, '
                    'then on the server run:')
        ds.code(doc, 'php tools/make_admin.php person@example.com     # then sign out and in again')
        self.p(doc, 'Staff land on the dashboard after signing in. Payments are in Paystack test mode: choose Mobile '
                    'Money (Paystack fills in its test number) or card (choose Success, or use Paystack’s test '
                    'card 4084 0840 8408 4081, any future expiry, CVV 408).')

    # ── Chapter 8 ──
    def ch_ai(self, doc):
        ai = self.ai
        self.h1(doc, 'AI Declaration (Task 1.4)')
        self.h2(doc, '8.1 General Declaration')
        self.p(doc, f'**AI contribution:** {self.pct(ai["overall"])} of the project was generated or assisted by AI; '
                    f'{self.pct(None if ai["overall"] is None else 100 - ai["overall"])} was completed independently.')
        self.p(doc, f'**Tool:** {ai["tool"]}.')
        self.p(doc, '**Basis for the estimate:** [[Explain how the percentage was estimated, e.g. share of code, '
                    'design and writing drafted with AI versus written or decided independently.]]')
        self.p(doc, f'**Why AI was used:** {ai["common"]["why"]}')
        self.p(doc, f'**Implications:** {ai["common"]["implications"]}')
        self.h2(doc, '8.2 Where the Declaration Appears')
        ds.bullets(doc, [
            '**Page by page:** Table 8.1 gives, for every page of the application, the share generated or assisted '
            'by AI, the share completed independently, the AI-assisted parts and what was done independently.',
            '**In every source file:** an “AI use:” comment in the file header.',
            '**In this report:** the declaration page, this chapter and Table 8.1.',
        ])
        rows = []
        for key, d in ai['pages'].items():
            rows.append((d['title'], self.pct(d['ai']), self.pct(d['own']), d['ai_parts'], d['own_parts']))
        self.tab(doc, ['Page', 'AI', 'Own', 'AI-assisted parts', 'Done independently'], rows,
                 'Page-by-page AI declaration', widths=[1.15, 0.5, 0.5, 2.15, 2.2], size=8.5)

    def ch_conclusion(self, doc):
        self.h1(doc, 'Conclusion')
        self.p(doc, 'Studio Visio moves a real Ghanaian paint business from phone and WhatsApp orders to an online shop '
                    'that helps customers decide, not only pay. Its visualiser lets a customer see a colour on their '
                    'own wall without giving up their photo; its calculator sells the right quantity at the lowest '
                    'price; and its payment flow accepts Mobile Money and card while making sure, on the server, that '
                    'every order is paid exactly once. The design keeps money decisions on the server, keeps private '
                    'data on the customer’s device where possible, and is tested end to end against the live site.')
        self.p(doc, 'The main limits are those of the hosting: the hop from Cloudflare to the course server is plain HTTP, '
                    'and staff accounts have no second factor. Before live trading, the business would add its own '
                    'Paystack keys, move to hosting with TLS end to end, add two-factor sign-in for staff, and replace '
                    'the non-commercial scene parser. Further work could add trade accounts with credit terms, saved '
                    'room projects for designers, and SMS updates for orders.')

    def references(self, doc):
        self.h_front(doc, 'References')
        refs = [
            'Chen, Z., Fang, G., Ma, X., & Wang, X. (2024). SlimSAM: 0.1% data makes Segment Anything slim. In '
            '_Advances in Neural Information Processing Systems 37_.',
            'Cloudflare. (n.d.). _Cloudflare Workers documentation_. Retrieved December 9, 2026, from '
            'https://developers.cloudflare.com/workers/',
            'Hugging Face. (n.d.). _Transformers.js documentation_. Retrieved December 9, 2026, from '
            'https://huggingface.co/docs/transformers.js',
            'Kirillov, A., Mintun, E., Ravi, N., Mao, H., Rolland, C., Gustafson, L., Xiao, T., Whitehead, S., Berg, A. C., '
            'Lo, W.-Y., Dollár, P., & Girshick, R. (2023). Segment anything. In _Proceedings of the IEEE/CVF '
            'International Conference on Computer Vision_ (pp. 4015–4026).',
            'Laudon, K. C., & Traver, C. G. (2021). _E-commerce 2021–2022: Business, technology, society_ (16th ed.). '
            'Pearson.',
            'Osterwalder, A., & Pigneur, Y. (2010). _Business model generation_. Wiley.',
            'OWASP Foundation. (2021). _OWASP Top 10:2021_. https://owasp.org/Top10/',
            'Paystack. (n.d.). _Paystack developer documentation: Accept payments, verify transactions and webhooks_. '
            'Retrieved December 9, 2026, from https://paystack.com/docs/',
            'Republic of Ghana. (2008). _Electronic Transactions Act, 2008 (Act 772)_.',
            'Republic of Ghana. (2012). _Data Protection Act, 2012 (Act 843)_.',
            'Republic of Ghana. (2019). _Payment Systems and Services Act, 2019 (Act 987)_.',
            'Republic of Ghana. (2020). _Cybersecurity Act, 2020 (Act 1038)_.',
            'Sommerville, I. (2016). _Software engineering_ (10th ed.). Pearson.',
            'Xie, E., Wang, W., Yu, Z., Anandkumar, A., Alvarez, J. M., & Luo, P. (2021). SegFormer: Simple and efficient '
            'design for semantic segmentation with transformers. In _Advances in Neural Information Processing Systems '
            '34_ (pp. 12077–12090).',
            'Zhou, B., Zhao, H., Puig, X., Fidler, S., Barriuso, A., & Torralba, A. (2017). Scene parsing through ADE20K '
            'dataset. In _Proceedings of the IEEE Conference on Computer Vision and Pattern Recognition_ '
            '(pp. 633–641).',
            'Zhou, C., Zhu, C., Xiong, Y., Suri, S., Xiao, F., Wu, L., Krishnamoorthi, R., Dai, B., Loy, C. C., Chandra, V., '
            '& Soran, B. (2025). EdgeTAM: On-device track anything model. In _Proceedings of the IEEE/CVF Conference on '
            'Computer Vision and Pattern Recognition_.',
        ]
        for r in refs:
            ds.hanging(doc, r)

    def appendices(self, doc):
        self.h_front(doc, 'Appendix A: Signed Agreement of Functionalities')
        self.p(doc, 'The agreement between Studio Visio Ltd, represented by its Director Joshua Quarcoo, and Andrew '
                    'Quarcoo is printed on the Visio Studio letterhead (Studio_Visio_Agreement.pdf). '
                    '[[Insert the scanned, signed copy here before submission.]]')
        rows = [(str(i), n, d) for i, (n, d) in enumerate(build_agreement.FUNCTIONALITIES, 1)]
        ds.table(doc, ['#', 'Agreed functionality', 'Description'], rows, widths=[0.35, 1.7, 4.45], size=9.5)
        self.h_front(doc, 'Appendix B: Running the Project Locally')
        ds.code(doc, 'cp core/db_cred.example.php core/db_cred.php               # MySQL login\n'
                     'cp core/paystack_cred.example.php core/paystack_cred.php   # Paystack test keys\n'
                     'php tools/install.php                                      # tables + catalogue\n'
                     'php -S 127.0.0.1:8090 -t . tools/dev_router.php            # or XAMPP htdocs\n'
                     'php tools/make_admin.php you@example.com                   # make an account staff\n\n'
                     'php tests/unit.php\n'
                     'node --test tests/validate.test.mjs\n'
                     'node tests/parity.mjs\n'
                     'php tests/http_test.php http://127.0.0.1:8090\n'
                     'cd deploy/worker && npm test\n\n'
                     'python3 docs/diagrams/render.py      # re-render the diagrams\n'
                     'python3 docs/report/build_report.py  # rebuild this report')


# ── two-pass page numbering ─────────────────────────────────────────────
ROMAN = ['', 'i', 'ii', 'iii', 'iv', 'v', 'vi', 'vii', 'viii', 'ix', 'x', 'xi', 'xii', 'xiii', 'xiv', 'xv']


def to_pdf(docx, outdir):
    soffice = shutil.which('soffice') or '/Applications/LibreOffice.app/Contents/MacOS/soffice'
    subprocess.run([soffice, '--headless', '--convert-to', 'pdf', '--outdir', str(outdir), str(docx)],
                   check=True, capture_output=True)
    return Path(outdir) / (Path(docx).stem + '.pdf')


def norm(s):
    return re.sub(r'\s+', ' ', s.replace('­', '')).strip()


def locate(pdf, report):
    """Map every TOC/figure/table key to the page label it lands on."""
    d = fitz.open(pdf)
    texts = [norm(p.get_text()) for p in d]
    # Front matter starts at the Declaration page (roman i); the body at CHAPTER 1 (arabic 1).
    front = next(i for i, t in enumerate(texts) if 'DECLARATION I hereby declare' in t)
    body = next(i for i, t in enumerate(texts) if 'CHAPTER 1: INTRODUCTION' in t)
    pages = {}
    keys = [(k, True) for _, k, _ in report.toc] + [(k, False) for _, k, _ in report.figs + report.tabs]
    for key, is_heading in keys:
        k = norm(key)
        start = front if (is_heading and k in FRONT_KEYS) else body
        for i in range(start, len(texts)):
            if k in texts[i]:
                pages[key] = ROMAN[i - front + 1] if i < body else str(i - body + 1)
                break
    return pages


FRONT_KEYS = {'DECLARATION', 'ABSTRACT', 'LIST OF FIGURES', 'LIST OF TABLES', 'LIST OF ABBREVIATIONS'}


def main():
    # Pass 0: plan the lists (their length must not change between passes).
    probe = Report()
    probe._plan = ([], [], [])
    probe.build()
    plan = (list(probe.toc), list(probe.figs), list(probe.tabs))
    with tempfile.TemporaryDirectory() as tmp:
        r1 = Report(); r1._plan = plan
        doc = r1.build(); f1 = Path(tmp) / 'pass1.docx'; doc.save(f1)
        pages = locate(to_pdf(f1, tmp), r1)
        r2 = Report(pages); r2._plan = plan
        doc = r2.build(); doc.save(OUT_DOCX)
        pdf = to_pdf(OUT_DOCX, tmp)
        check = locate(pdf, r2)
        shutil.copy(pdf, OUT_PDF)
    missing = [k for _, k, _ in plan[0] + plan[1] + plan[2] if k not in pages]
    moved = [k for k in pages if check.get(k) != pages[k]]
    print(f'report: {OUT_DOCX.name} ({fitz.open(OUT_PDF).page_count} pages), {len(plan[1])} figures, {len(plan[2])} tables')
    if missing: print('  not found in PDF:', missing)
    if moved: print('  page numbers moved on pass 2:', moved)
    ag = build_agreement.build()
    with tempfile.TemporaryDirectory() as tmp:
        shutil.copy(to_pdf(ag, tmp), ag.with_suffix('.pdf'))
    print(f'agreement: {ag.name} + .pdf')


if __name__ == '__main__':
    main()
