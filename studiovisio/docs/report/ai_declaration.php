<?php
/**
 * ai_declaration.php — the AI declaration data for the project report
 * (CS442 final project, Task 1.4). Read by build_report.py; it is not part
 * of the website.
 *
 * ONE PLACE TO EDIT. Percentages are the author's own honest estimate:
 *   AI_DECLARATION_OVERALL  the whole project
 *   'ai' on a page          that page's share generated or assisted by AI;
 *                           null uses the overall figure.
 * The independent share is always 100 − AI, so the two add up to 100%.
 * While a figure is null the report shows a highlighted blank rather than
 * a number nobody has confirmed.
 *
 * Each page also states which parts AI assisted with, why, and what the
 * student did independently. Keep these true: they are part of the
 * academic declaration, not marketing copy.
 *
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
 */

/** Overall share of the project generated or assisted by AI, 0–100, or null until confirmed. */
const AI_DECLARATION_OVERALL = null;

/** Tool named in every declaration. */
const AI_DECLARATION_TOOL = 'Claude (Anthropic), used through Claude Code';

/** Said on every page: why AI was used, and the implications. */
const AI_DECLARATION_COMMON = [
    'why'          => 'To speed up drafting of routine code (page templates, form handling, SQL '
                    . 'statements) and to get a second opinion on security, so more time went into '
                    . 'the business rules, testing and the parts that make this shop different.',
    'implications' => 'AI output can be wrong or insecure while looking confident. Every AI-assisted '
                    . 'part was read, run and tested before use (tests/unit.php, tests/parity.mjs, '
                    . 'tests/http_test.php), and the student remains responsible for all of it. '
                    . 'No customer data was ever given to the AI.',
];

/**
 * Per page, keyed by the script path from the app root. 'ai' => null means
 * "use the overall figure". 'ai_parts' = where AI helped; 'own' = what the
 * student did independently and why.
 */
const AI_DECLARATION_PAGES = [
    'index.php' => ['ai' => null, 'title' => 'Home',
        'ai_parts' => 'Layout markup and CSS for the hero before/after slider and the collection strips.',
        'own'      => 'Brand story, wording, choice of photos and colour collections for the Design Studio.'],
    'views/shop.php' => ['ai' => null, 'title' => 'Shop',
        'ai_parts' => 'Search/filter query building and the product grid template.',
        'own'      => 'Product range, categories and prices, agreed with the Design Studio.'],
    'views/product.php' => ['ai' => null, 'title' => 'Product',
        'ai_parts' => 'The colour/finish/size picker script and its live price display.',
        'own'      => 'Tin sizes, finish multipliers and product descriptions; checked prices against the server.'],
    'views/colours.php' => ['ai' => null, 'title' => 'Colour card',
        'ai_parts' => 'Swatch grid template and readable text colour on each swatch.',
        'own'      => 'The 30 colours, their codes, names and the 6 collections.'],
    'views/colour.php' => ['ai' => null, 'title' => 'Colour',
        'ai_parts' => 'Page template and the "goes well with" suggestions query.',
        'own'      => 'Colour descriptions and which products can be tinted.'],
    'views/visualiser.php' => ['ai' => null, 'title' => 'Wall visualiser',
        'ai_parts' => 'Integration of the in-browser segmentation models (Transformers.js), the recolouring '
                    . 'that keeps light and shadow, and the worker plumbing.',
        'own'      => 'Chose and measured the models on test rooms (prototypes/paint-visualizer), decided '
                    . 'photos never leave the browser, and tested on real Accra houses.'],
    'views/calculator.php' => ['ai' => null, 'title' => 'Paint calculator',
        'ai_parts' => 'The cheapest-mix-of-tins search and its browser/server parity test.',
        'own'      => 'Coverage figures, door/window allowances and the rule that the server reprices everything.'],
    'views/studio.php' => ['ai' => null, 'title' => 'Design Studio',
        'ai_parts' => 'Upload form and image re-encoding (strips GPS EXIF data).',
        'own'      => 'Colour-match process with the Design Studio and the privacy decision on photos.'],
    'views/cart.php' => ['ai' => null, 'title' => 'Cart',
        'ai_parts' => 'Cart line template and quantity update script.',
        'own'      => 'Cart rules (guest cart kept at sign-in, prices always read fresh).'],
    'views/checkout.php' => ['ai' => null, 'title' => 'Checkout',
        'ai_parts' => 'Paystack inline integration and the payment re-check flow.',
        'own'      => 'Delivery/pickup rules and fees, Mobile Money + card requirement, test payments in Paystack test mode.'],
    'views/login.php' => ['ai' => null, 'title' => 'Sign in',
        'ai_parts' => 'Rate limiting and timing-safe sign-in checks.',
        'own'      => 'Lock-out thresholds and wording; tested lock-out on the live site.'],
    'views/register.php' => ['ai' => null, 'title' => 'Create an account',
        'ai_parts' => 'Form validation and password rules.',
        'own'      => 'Customer types (homeowner, designer, contractor, business) from the business plan.'],
    'views/policies.php' => ['ai' => null, 'title' => 'Policies',
        'ai_parts' => 'First draft of the policy text.',
        'own'      => 'Delivery, returns and privacy terms checked against how the Design Studio works.'],
    'views/account/orders.php' => ['ai' => null, 'title' => 'My orders',
        'ai_parts' => 'Order list template and the "check payment" re-verification.',
        'own'      => 'Order stages (paid → being mixed → ready → delivered) agreed with the Design Studio.'],
    'views/account/order.php' => ['ai' => null, 'title' => 'Order',
        'ai_parts' => 'Receipt/invoice template and WhatsApp enquiry link.',
        'own'      => 'Invoice numbering and what a receipt must show.'],
    'views/account/profile.php' => ['ai' => null, 'title' => 'My details',
        'ai_parts' => 'Profile form handling.',
        'own'      => 'Which customer details are needed for delivery.'],
    'views/account/requests.php' => ['ai' => null, 'title' => 'Colour matches',
        'ai_parts' => 'Request list template and private photo serving.',
        'own'      => 'Request stages (new, mixing, ready, closed).'],
    'views/admin/index.php' => ['ai' => null, 'title' => 'Dashboard',
        'ai_parts' => 'Sales and top-colour report queries.',
        'own'      => 'Which figures the Design Studio needs to see each day.'],
    'views/admin/orders.php' => ['ai' => null, 'title' => 'Orders',
        'ai_parts' => 'Order queue filters.',
        'own'      => 'Fulfilment workflow.'],
    'views/admin/order.php' => ['ai' => null, 'title' => 'Order (staff)',
        'ai_parts' => 'Printable mixing sheet layout and status change form.',
        'own'      => 'What the mixing sheet must show the person tinting the paint.'],
    'views/admin/requests.php' => ['ai' => null, 'title' => 'Colour matches (staff)',
        'ai_parts' => 'Request queue template.',
        'own'      => 'Staff note and status process.'],
    'views/admin/customers.php' => ['ai' => null, 'title' => 'Customers',
        'ai_parts' => 'Customer list query (totals per customer).',
        'own'      => 'Customer segments used in the business plan.'],
    'views/admin/colours.php' => ['ai' => null, 'title' => 'Colours (staff)',
        'ai_parts' => 'Colour and collection editing forms.',
        'own'      => 'Colour card content.'],
    'views/admin/products.php' => ['ai' => null, 'title' => 'Products',
        'ai_parts' => 'Product list template.',
        'own'      => 'Catalogue.'],
    'views/admin/product_edit.php' => ['ai' => null, 'title' => 'Edit product',
        'ai_parts' => 'Product form with image upload checks.',
        'own'      => 'Product data and prices.'],
    'views/admin/categories.php' => ['ai' => null, 'title' => 'Categories',
        'ai_parts' => 'Category form.',
        'own'      => 'Category structure.'],
    'views/admin/pricing.php' => ['ai' => null, 'title' => 'Pricing & settings',
        'ai_parts' => 'Settings form handling.',
        'own'      => 'Tin prices, finish multipliers, delivery fee and free-delivery threshold.'],
    'views/admin/security.php' => ['ai' => null, 'title' => 'Security log',
        'ai_parts' => 'Audit log view and OWASP review suggestions.',
        'own'      => 'Decided what must be logged and reviewed the findings in SECURITY.md.'],
];

/**
 * The declaration for one page.
 * @return array ['ai' => ?int, 'own' => ?int, 'title', 'ai_parts', 'own_parts', 'why', 'implications', 'tool']
 */
function ai_declaration_for($key)
{
    $page = AI_DECLARATION_PAGES[$key] ?? ['ai' => null, 'title' => '', 'ai_parts' => '', 'own' => ''];
    $ai = $page['ai'] ?? AI_DECLARATION_OVERALL;
    $ai = $ai === null ? null : max(0, min(100, (int) $ai));
    return [
        'ai'           => $ai,
        'own'          => $ai === null ? null : 100 - $ai,
        'title'        => $page['title'],
        'ai_parts'     => $page['ai_parts'],
        'own_parts'    => $page['own'],
        'why'          => AI_DECLARATION_COMMON['why'],
        'implications' => AI_DECLARATION_COMMON['implications'],
        'tool'         => AI_DECLARATION_TOOL,
    ];
}
