# Studio Visio: diagrams

PlantUML sources (`.puml`) with rendered `.png` (180 dpi) and `.svg` copies.
Every diagram was drawn from the code in this repository (schema, core/,
classes/, controllers/, actions/, views/, js/). To render them again, run
`python3 docs/diagrams/render.py`. It uses the public PlantUML server, so
Java and Graphviz are not needed. Pass names to render only some of them,
for example `python3 docs/diagrams/render.py erd class`.

| File | Figure caption |
|------|----------------|
| `erd` | Entity-relationship diagram of all 16 `sv_` tables, showing primary keys, foreign keys, key columns and crow's-foot cardinalities. |
| `erd-catalogue` | ERD part 1: the colour card, the product catalogue and the tin prices for each product (collections, colours, categories, products, product_sizes, tin_sizes, finishes). |
| `erd-orders-payments` | ERD part 2: customers, the cart (guest or customer `owner_key`), orders, line-item snapshots and payments with their unique Paystack reference. |
| `erd-security` | ERD part 3: colour-match requests, shop settings, rate-limit windows (hashed keys) and the security audit log. |
| `class` | Class diagram of the Database base class, the five models, the five controllers and the procedural core helper modules. |
| `layers` | Layered architecture: views and browser JavaScript → actions → controllers → models → Database (PDO) → MySQL, with core/ as a cross-cutting layer. |
| `components` | Component diagram of the browser modules, the PHP application's components, MySQL and the external services (Paystack, jsDelivr, Hugging Face, Google Fonts, WhatsApp). |
| `deployment` | Deployment diagram: browser → Cloudflare edge and the `paint-visiostudioworks` Worker (HTTPS, paint.visiostudioworks.com) → Apache/PHP 8.3 on the course server 169.239.251.102:442 → MySQL, plus Paystack and the CDNs. |
| `usecase` | Use-case diagram for the Guest, Customer, Staff and Paystack actors. |
| `userflow-customer` | Customer journey: browse, visualise or calculate, add to the cart, sign in with the guest cart merged, check out, pay by Mobile Money or card through Paystack, then the receipt, order tracking and WhatsApp. |
| `userflow-staff` | Staff journey: dashboard, order queue and status changes with the mixing sheet, colour-match requests, catalogue, pricing and settings, customers and the security log. |
| `sequence-checkout-payment` | Checkout and payment sequence: `checkout_start.php` writes a pending order, the Paystack popup takes the payment, the callback calls `OrderController::settle()`, which verifies with Paystack and then calls `Order::markPaid()` (row lock and UNIQUE reference). The cart is emptied only if it has not changed. |
| `sequence-webhook` | Paystack webhook sequence: HMAC-SHA512 signature check (401 and an audit entry when it fails), then a server-to-server re-verification before the order is settled, with 500 asking Paystack to retry. |
| `sequence-visualiser` | Visualiser sequence: the wall photo stays in the browser (page.js → models.js → Web Worker running the segmenter and scene parser → engine.js recolour). Only the plan's litres go to `cart_add_plan.php`, which prices them again on the server. |
| `state-order` | Order status state machine (`sv_orders.status`) showing what triggers each transition and what `OrderController::setStatus()` actually allows. |
| `state-colour-request` | Colour-match request state machine (`sv_colour_requests.status`: new, mixing, ready, closed). |
| `api-map` | API map: every HTTP endpoint in actions/ and actions/admin/ with its method, required auth, CSRF mechanism, request and response type and rate limits, plus the one outbound Paystack API call and the inbound webhook. |
| `validation-flow` | Input validation in two layers: the browser (js/validate.js) gives instant feedback, while the server (core/validate.php) refuses anything invalid no matter how it was sent. |
| `flowchart-pricing` | Pricing algorithm flowchart: wall size → paintable area → litres → cheapest mix of 1, 4 and 20 L tins (unbounded knapsack in `tins_for()`), finish multiplier, and the delivery-fee rule. |
| `sitemap` | Site map of the public, customer and staff pages in views/ and the main navigation between them. |
