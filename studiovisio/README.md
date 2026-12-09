# Studio Visio: paint shop with a "try it on your wall" visualiser

E-commerce final project. Studio Visio's **Design Studio** supplies paint to
homeowners, interior designers and contractors. Until now, enquiries and
orders came in by phone and WhatsApp. This site lets customers:

- browse the colour card (30 colours, 6 collections), or ask for a custom match;
- **upload a photo of their wall and repaint it** in the browser. The AI outlines
  the wall they tap and keeps the photo's light and shadow
  (`prototypes/paint-visualizer/README.md` explains how the AI was chosen and measured);
- get **exactly the paint they need**: wall sizes become litres, and litres
  become the cheapest mix of 1, 4 and 20 L tins;
- buy testers, primers and tools;
- pay with **Mobile Money or card through Paystack**, for delivery or pickup;
- follow each order (paid → being mixed → ready → delivered) and ask about
  it on WhatsApp.

Staff get a dashboard covering sales, top colours, who is buying and how
they pay. They can also manage the order queue (with a printable mixing
sheet), colour-match requests, the colour card, products and tin prices,
finishes, delivery and contact settings.

PHP 8 + MySQL, MVC with no framework, as in the lab app (`ecomlab/`), whose
security-reviewed core this reuses.

## Layout

```
index.php                home
views/                   pages (colours, colour, shop, product, visualiser,
                         calculator, studio, cart, checkout, login, register,
                         account/*, admin/*); layout/ holds shared partials
actions/                 form and JSON endpoints; admin/ is staff only
controllers/             rules and validation
classes/                 models (SQL only; views/admin/security.php is the one
                         page that reads its table directly)
core/                    session, security headers, input validation, helpers,
                         Paystack, pricing
js/                      app.js (every page), product.js, calculator.js,
                         checkout.js, pricing.js, validate.js (form checks),
                         visualiser/ (the AI engine)
css/style.css            the whole design (a colour-house look: white space,
                         black type, Inter; the colours are the only colour)
database/studiovisio.sql schema and starter catalogue
tools/                   install.php, make_admin.php, deploy.sh, dev_router.php
tests/                   unit.php, parity.mjs, http_test.php
deploy/worker/           Cloudflare Worker for https://paint.visiostudioworks.com
docs/diagrams/           ERD, UML, user flows, API map (PlantUML + PNG/SVG)
docs/report/             the project report and agreement (.docx/.pdf) and their generator
```

## How payment is kept honest

1. **Pay** posts the checkout form to `actions/checkout_start.php`. The
   server prices the cart from the database and writes a *pending* order with
   its own reference and a snapshot of the lines. It returns the amount to
   charge; the page never sets it.
2. Paystack's popup charges that reference (Mobile Money or card).
3. The order is marked paid only after Paystack's API, called from the server
   with the secret key, confirms that reference succeeded in GHS for at least
   the order total (`OrderController::settle`). Three routes lead there: the
   browser callback, the signed webhook (`actions/paystack_webhook.php`), and
   a re-check whenever the customer reopens checkout, or presses **Check
   payment** on an unpaid order. The re-check covers a Mobile Money approval
   that arrives after the popup has closed.
4. `Order::markPaid` locks the order row, and `sv_payments.reference` is
   UNIQUE, so the callback and the webhook cannot record one payment twice.
   The cart is emptied only if it has not changed since checkout.

The visualiser and calculator also show prices in the browser
(`js/pricing.js`). The server ignores those figures and works the tins out
again (`core/pricing.php`). `tests/parity.mjs` checks the two always agree.

## Running locally

```
cp core/db_cred.example.php core/db_cred.php          # set your MySQL login
cp core/paystack_cred.example.php core/paystack_cred.php   # Paystack test keys
php tools/install.php                                 # tables + catalogue
php -S 127.0.0.1:8090 -t . tools/dev_router.php       # or put it in XAMPP htdocs
```

Register on the site, then make yourself staff:
`php tools/make_admin.php you@example.com` (sign out and in again).

Paystack test mode: Mobile Money uses Paystack's pre-filled test number. For
card, pick **Success** or use 4084 0840 8408 4081, any future expiry, CVV
408. Paystack refuses customer emails on reserved domains such as `.test`.

## Tests

```
php tests/unit.php                 # 173 checks: pricing, delivery, helpers, proxy trust, validation
node --test tests/validate.test.mjs # 109 checks: browser validation agrees with the server's
node tests/parity.mjs              # 500 random cases: browser and server price alike
php tests/http_test.php [base-url] # 210 end-to-end checks against a running copy
cd deploy/worker && npm test       # 13 checks: the domain's Worker
```

`http_test.php` signs up throwaway customers and runs every flow as a
browser would, then deletes everything it made. It covers sign-up rules,
guest carts carried over at login, each cart rule, server-side pricing of
visualiser plans, checkout, forged and other customers' payment references,
webhook signatures, paying exactly once, CSRF on every form, staff-only
pages and actions, upload checks (a PHP file renamed `.png`), and HTML
escaping. It also calls Paystack's test API, to show that an unpaid reference
is never accepted.

Checked by hand in Chrome (localhost, Paystack test mode):
- the visualiser found three walls in a room;
- adding them to the cart gave the same prices;
- registering kept the guest cart;
- a Mobile Money test payment was recovered after its popup closed;
- a card test payment went straight to the receipt;
- the dashboard showed both.

## Deploying

**Live:** <https://paint.visiostudioworks.com/> (HTTPS, through a Cloudflare
Worker) and, directly, <http://169.239.251.102:442/~andrew.quarcoo/studiovisio/>.

The live server is `169.239.251.102`, and the app lives at
`~/public_html/studiovisio`, at
<http://169.239.251.102:442/~andrew.quarcoo/studiovisio/>. It shares the one
database the host allows with the lab's shoppn tables. Every table here
starts with `sv_`, and the installer touches nothing else.

Once only, set up key login (asks for the server password once):

```
ssh-keygen -t ed25519 -f ~/.ssh/ecom_deploy -N ''
ssh-copy-id -i ~/.ssh/ecom_deploy.pub -p 422 andrew.quarcoo@169.239.251.102
```

Then `tools/deploy.sh`. The first deploy copies the database login and
Paystack test keys from the server's own shoppn config, so no credential
leaves your machine. Set the webhook URL in the Paystack dashboard to
`https://paint.visiostudioworks.com/actions/paystack_webhook.php`.

### The domain: paint.visiostudioworks.com

```
visitor ──HTTPS──▶ Cloudflare ──▶ Worker paint-visiostudioworks ──HTTP :442──▶ Apache/PHP
```

The course server has no domain or TLS, and serves the app under a user-dir
path on port 442. `deploy/worker/` is a Cloudflare Worker on the custom
domain that maps `/x` to `/~andrew.quarcoo/studiovisio/x` on the server,
redirects HTTP to HTTPS, refuses path tricks, rewrites redirects, caches only
static files, and sends the visitor's real IP and scheme with a shared secret
(`core/proxy.php` checks it; see SECURITY.md, A04).

```
tools/deploy.sh --worker         # app + Worker
tools/deploy.sh --proxy-secret   # app + Worker + a new shared secret, written
                                 # straight to the server and to Cloudflare
```

Apache settings are in `.htaccess` files:
- `core/`, `classes/`, `controllers/`, `database/`, `tests/`, `tools/`,
  `error/` and the colour-match photos are closed to the web;
- nothing in `images/` can run as a script;
- `js/visualiser/` sends the cross-origin isolation headers the AI worker
  needs.

## Licences

The sample photos are from Wikimedia Commons (CC BY / BY-SA). They are
credited on the pages that show them. The visualiser's scene parser
(SegFormer, NVIDIA licence) is for non-commercial use, which is fine for
this coursework. A commercial launch would need a different parser; see the
prototype README.
