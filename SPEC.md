# SPEC: Performant Product Labels for WooCommerce

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-product-labels` (free on WordPress.org: the plugin page redirected to search on 2026-12-25; recheck before submission). The repository is `performant-product-labels` |
| Status | draft |
| Category | store-operations |
| Last updated | 2026-12-28 |
| Minimum versions | WordPress 6.8, PHP 8.0, WooCommerce: the current release and the one before it (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-product-labels.md` (figures of 2026-12-25) |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |
| Prefix | `perflabels_` (options, hooks, transients); REST: none in v0.1; PHP namespace `Performant\ProductLabels`; text domain `performant-product-labels`; admin-post actions `perflabels_*`; CLI none in v0.1 |

## 1. One-liner

Print product and shelf labels with name, SKU, price and a barcode on common label sheets, from your browser. No account, nothing sent anywhere.

(143 characters.)

## 2. The problem and who has it

A shop that stocks shelves, bins or boxes needs a label for each product with its SKU as a barcode. Today the owner types labels into a word processor, or installs a barcode plugin whose free version prints nothing. A label with a wrong barcode costs a mis-picked order.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Store owner or stock person | Pick products, pick a sheet, print labels that scan | The barcode scans; the labels line up with the sheet's cells; it took under two minutes |
| Warehouse or shelf stocker | Labels for bins and shelves with SKU and name | Readable at arm's length; the same SKU always gives the same bars |
| Agency or developer | Add labels to a client's store without touching products | Read-only; no library; no outside request |

## 3. Evidence: the pains we fix

From the plugin pages and review titles read on 2026-12-25 (titles only, no names).

| # | Pain (their words) | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | The free version prints nothing: "Free version does nothing" (twice), "Plugin for print barcodes without print function" | [reviews of a4-barcode-generator](https://wordpress.org/support/plugin/a4-barcode-generator/reviews/?filter=1) | Everything in v0.1 is free and prints (F1 to F5) |
| P2 | Price: "Not free at all", "Soooo Expensive", "Beyond Overpriced" | [same reviews](https://wordpress.org/support/plugin/a4-barcode-generator/reviews/?filter=1) | No paid gate in v0.1 (§12 `NoPaidGateTest`) |
| P3 | A plugin that stores the number but cannot print labels | [EAN for WooCommerce](https://wordpress.org/plugins/ean-for-woocommerce/) | It prints labels from the SKU (or a GTIN already in WooCommerce) |
| P4 | Printed sheets drift off the cells (a physical problem; margins differ by printer) | none: our own design risk (research "What it takes") | A calibration page and an offset setting (F5) |

## 4. Competitors and our angle

Read on 2026-12-25 from the WordPress.org plugin API and plugin pages; no plugin was installed.

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [Barcode Generator & Label Printing](https://wordpress.org/plugins/a4-barcode-generator/) | 900+ | 2026-11-19 | 4.5/5 (74) | Its page lists Code 128, Code 39, UPC, EAN, GS1, DataMatrix, QR; A4, Letter and roll sizes | 8 of 74 reviews are one star; titles say the free version does nothing or costs too much; which features are paid is not stated in the API text |
| [EAN for WooCommerce](https://wordpress.org/plugins/ean-for-woocommerce/) | 10,000+ | 2026-11-19 | 4.9/5 (56) | Stores and shows the product number | Not a label printer |
| [Barcode Generator for WooCommerce](https://wordpress.org/plugins/barcode-generator-for-woocommerce/) | 200+ | 2026-12-17 | no ratings | Generates barcodes | Not read in detail |
| [WebToffee Print Invoices, Packing Slips, Labels](https://wordpress.org/plugins/print-invoices-packing-slip-labels-for-woocommerce/) | not recorded | not recorded | not recorded | Shipping labels | Shipping labels, not shelf labels |

**Our angle in one sentence:** a free label printer that prints: SKU barcodes on common sheets, correct bars proven by tests, no account and no outside request.

**Parity with the closest competitor's free version** (the a4 plugin; its free and paid split is not stated in what was read, so rows are what its page lists).

| Their free version | Ours (v0.1 / later / not doing) | Where |
| --- | --- | --- |
| Code 128 | v0.1 | F3 |
| EAN | v0.1 (EAN-13) | F3 |
| UPC, Code 39, GS1 | later (UPC-A is EAN-13 with a leading zero: recorded in §15) | §7 |
| QR, DataMatrix | Pro candidate (§7); never a library in free | §7 |
| A4 and Letter sheets | v0.1: a few common sheet sizes | F2 |
| Thermal roll sizes | v0.1: one roll size; others later | F2 |
| Print from the product list | v0.1: a bulk action | F1 |

**v0.2 rows** (the "later" rows above, written as features; v0.1 rows are unchanged):

| Their free version | Ours | Where |
| --- | --- | --- |
| UPC | **v0.2**: UPC-A, drawn by our own encoder | F8 |
| Code 39 | **v0.2**: own encoder | F7 |
| GS1 | v0.3: GS1-128 with application identifier (01) GTIN only (§7) | §7, §15 item 8 |
| QR, DataMatrix | not in free for now: a Pro candidate, from our own encoder (§7) | §7 |
| Thermal roll sizes | **v0.2**: more rows in the sheet-size table | F9 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | Product Labels for WooCommerce |
| Tags (up to 5) | barcode, labels, woocommerce, sku, print labels |
| Other phrases for the readme | barcode labels for woocommerce; woocommerce barcode generator; product label printing; shelf labels; sku barcode |

How these were chosen: competitors are named "Barcode Generator" and "Label Printing". Search volumes were not measured. The readme's first line says "barcode labels" so the search phrase is covered while the name stays as set. `woocommerce` names a product we work with (NAMING rule 4).

## 6. Must never

On top of STANDARDS §1. Checked against §4: no competitor's free version is stricter.

1. **Write to a product** (meta, price, stock, anything) or any order. Read-only (F1, `NoWriteTest`).
2. **Print a wrong barcode.** A SKU Code 128 cannot hold (a character outside ASCII 32 to 126, or empty) prints no bars and says so on the label (F3). A GTIN with a wrong check digit is not drawn as EAN-13 (F3).
3. **Send anything anywhere.** No outside request, no font or script from a CDN, no telemetry (§13).
4. **Load a library for the encoder.** Code 128 and EAN-13 are drawn by our own code (§9).
5. **Render an unbounded page.** A page-load makes at most the cap of labels (F4).
6. **Load on the storefront.** No script, style or query of ours on a public page (§10).
7. **Print for a user without `edit_products`.**

## 7. Scope

What v0.1 does, all of it free.

| Capability | In v0.1 |
| --- | --- |
| A bulk action "Print labels" on the product list, and a "Print labels" screen where products are picked by search | yes (F1) |
| A layout choice: a few common sheet sizes and one roll size, from a table in the code | yes (F2) |
| A count per product (1 to 999), and "one per unit in stock" as a preset | yes (F1) |
| Label content: name, SKU, optional price, barcode; choice of barcode type | yes (F3) |
| Code 128 and EAN-13 as inline SVG from our own encoder | yes (F3) |
| A print-styled page with `@page` rules, printed from the browser | yes (F4) |
| A calibration page and offset setting (horizontal and vertical, in millimetres) | yes (F5) |
| Variations: one label per chosen variation, with its own SKU | yes (F1) |
| Developer filters (§9) | yes |

**Not doing (v1), and why:**
- **QR and DataMatrix:** not in free for now; a **Pro candidate**. They need a large encoder, and §6 Must never 4 rules out a library. If built, it is our own encoder with a known-code test table (like `Code128Test`), in the Pro repo.
- **Fonts:** not doing. The print page uses the system font stack; a bundled font adds weight and a CDN font breaks §6 Must never 3. A font-size choice (small, normal, large) may come later as a free setting.
- **Writing a GTIN or barcode number to products:** not this plugin's job; v0.1 reads what WooCommerce holds.
- **Direct printing to a thermal printer, PDF files:** the browser's print dialog does it.
- **Shipping labels and order labels:** another job.
- **GS1 beyond GS1-128 with (01) GTIN:** not doing. (GS1-128 with (01) is v0.3 below; UPC-A and Code 39 were "later" when v0.1 was written; they are the v0.2 rows below.)

**v0.2 (the second version, all of it free).** Written from the "later" lines above. Nothing in v0.2 sends data off the site, adds a dependency or stores new personal data. The first release, 0.1.0, ships the v0.2 rows too, so the readme's changelog lists them under 0.1.0.

| Capability | In v0.2 |
| --- | --- |
| **v0.2:** Code 39 as a barcode type, from our own encoder | yes (F7) |
| **v0.2:** UPC-A as a barcode type, from our own code (EAN-13 with a leading zero) | yes (F8) |
| **v0.2:** More roll sizes in the sheet-size table | yes (F9) |

**v0.3 (decided, not built).** Mike accepted the recommendations on #93 (2026-12-30). Build issues are filed after this change merges; they are `priority:3` banked work. Nothing in v0.3 sends data off the site or adds a dependency.

| Capability | In v0.3 |
| --- | --- |
| **Layout editor (custom sheet sizes).** Stored in a new option, validated like `perflabels_layouts` (§9 already lets a developer add rows by filter). Removed on uninstall unless "Keep print settings" is ticked (§14). | later free version, after 0.1.0 ships |
| **Logo and image labels.** After the layout editor. An attachment ID stored per layout; the image is read from the site's own media library, never a URL from outside (§6 Must never 3). Uninstall removes the stored IDs like the layouts. | later free version |
| **GS1-128**, application identifier (01) GTIN only, built on `Barcode\Code128` (set C and FNC1), with a known-code test table | later free version |

**Pro candidates (not built here):** QR and DataMatrix (own encoder, see "Not doing"). Pro code lives in the private Pro repo; the free plugin gains a hook if Pro needs one.

## 8. User flows and acceptance criteria

Terms. A **label** is one printed cell. A **sheet size** is a row of the table in §9 (page size, columns, rows, cell size, margins). A **barcode source** is the SKU, or the product's GTIN where WooCommerce provides one (§15 item 2).

1. **F1: Pick products and counts.** On the product list, select products, bulk action "Print labels"; or open WooCommerce → Print labels and search for products. Both lead to one screen listing the picked products with a count each.
   - [ ] Given three products selected in the list, when "Print labels" is applied, then the screen lists those three with count 1.
   - [ ] Given a variable product, then its variations are listed as separate rows, each with its own SKU, and the parent is not printed unless it has a SKU.
   - [ ] Given the preset "one per unit in stock", then the count is the stock quantity, capped at the cap (F4); a product that does not manage stock gets 1.
   - [ ] Given a user without `edit_products`, when opening the screen or posting, then it is refused (capability and nonce).
   - [ ] Given any use of the screen, then no product's meta, price or stock changed (`NoWriteTest`).
2. **F2: Choose a layout.** A select of sheet sizes; the choice is remembered per user.
   - [ ] Given the list in §9, then each layout shows its page size, grid and cell size, and "roll" shows one label per page.
   - [ ] Given a layout, when previewed, then the preview grid matches the table row exactly (columns, rows, cell size in millimetres).
   - [ ] Given a user chose a layout earlier, then it is preselected next time.
3. **F3: Label content and barcode.** Options: show price (off by default), barcode type Code 128 or EAN-13 (and UPC-A and Code 39, F7 and F8, and GS1-128 (v0.3)), barcode source.
   - [ ] Given SKU `ABC-123`, then the label has the name, the SKU as text, and a Code 128 SVG whose bars equal the known pattern in the test table.
   - [ ] Given a SKU with a character Code 128 cannot hold (for example `É` or an empty SKU), then no bars are drawn and the label says "Barcode not possible: SKU has characters Code 128 cannot hold" (or "no SKU").
   - [ ] Given EAN-13 and a 13-digit GTIN with a correct check digit, then the SVG matches the known pattern; with a wrong check digit or not 13 digits, then no bars and a message on the label. A 12-digit number gets the check digit computed only if the owner ticks "Add the check digit" (default off).
   - [ ] Given a long name, then it is cut to the cell with an ellipsis, never overflowing into the next cell.
   - [ ] Given price on, then the price is the product's current price formatted by WooCommerce, tax shown as the shop shows it.
   - [ ] Given any label, then the bars are drawn as SVG rectangles with a quiet zone of at least the standard's minimum, and no text is rendered by the barcode itself.
4. **F4: Print page and cap.** "Print" opens the print-styled page and the browser's print dialog.
   - [ ] Given 30 labels on a 21-label sheet, then the page breaks after 21 and the second page holds 9; no cell is split across pages.
   - [ ] Given a total above the cap (500 labels per page-load), then only the cap is rendered, and the screen says how many were left out and how to print the rest.
   - [ ] Given the print page, then it has `@page` size and margins from the layout, the admin chrome is hidden in print, and no outside file is loaded.
5. **F5: Calibration.** A "Calibration page" prints a one-page grid of the chosen layout with outlines, corner marks and a 1 mm ruler. Two settings: horizontal and vertical offset, −10 to +10 mm in 0.1 mm steps, saved per layout.
   - [ ] Given offset (+1.5, −0.5), then the print page shifts the grid by exactly those millimetres (checked in the generated CSS).
   - [ ] Given an offset outside the range, then it is clamped and the screen says so.
   - [ ] Given the calibration page is printed on the sheet size, then the outlines match the cells of the layout in the table (documented in the readme with a how-to; the physical check is manual, §12).
6. **F6: Empty and error states.**
   - [ ] Given no products picked, then "Pick products to print labels" and the picker, not an empty page.
   - [ ] Given a product with no SKU, then the label prints with the name and "no SKU", no bars.

### v0.2 features

Terms are as above. The Must never rules apply unchanged: a barcode a type cannot hold prints no bars and says so (Must never 2).

7. **F7 (v0.2): Code 39.** "Code 39" is added to the barcode type select (F3). Its states: the select and the label, no new screen.
   - [ ] Given a SKU made only of characters in the Code 39 table and the type Code 39, then the label has the name, the SKU as text and a Code 39 SVG whose bars equal the known pattern in the test table, with start and stop characters.
   - [ ] Given a SKU with a character Code 39 cannot hold (or an empty SKU), then no bars are drawn and the label says "Barcode not possible: SKU has characters Code 39 cannot hold" (or "no SKU").
   - [ ] Given lowercase letters, then the label does not change the case silently: no bars and the message above, unless the owner ticks "Use capitals for Code 39" (default off, kept in `perflabels_prefs`).
   - [ ] Given a user without `edit_products`, then the type cannot be used: the screen and the post are refused as in F1.
   - [ ] Given any Code 39 label, then it has a quiet zone and the bars are SVG rectangles, as in F3.
8. **F8 (v0.2): UPC-A.** "UPC-A" is added to the barcode type select. Its states: the select and the label.
   - [ ] Given a 12-digit number with a correct check digit, then the SVG is the bar pattern of the EAN-13 for "0" plus those digits (known table in the test).
   - [ ] Given a wrong check digit or a number that is not 12 digits, then no bars and a message on the label. An 11-digit number gets the check digit computed only if the owner ticks the existing "Add the check digit" (default off).
   - [ ] Given UPC-A chosen and the source holds a 13-digit GTIN starting with 0 and a correct check digit, then it is drawn as UPC-A from its last 12 digits; any other 13-digit number gets the message "Barcode not possible: not a UPC-A number".
   - [ ] Given a user without `edit_products`, then refused as in F1.
9. **F9 (v0.2): More roll sizes.** The layout select (F2) lists the new roll rows. Its states: the select, the preview and the print page.
   - [ ] Given each new roll row, then it shows one label per page, and the preview and the `@page` size equal the row in millimetres.
   - [ ] Given a roll row whose cell does not fit its page, then the row is ignored and the table test fails (as for every row, §12 `LayoutsTest`).
   - [ ] Given a user who chose a layout that a later version removed, then the default layout is used and the screen says so; nothing is deleted.
   - [ ] Given a user without `manage_woocommerce`, then the offsets of the new rows cannot be changed (as F5).

## 9. Design

**Components** (one job each):

| # | Component | Responsibility | Depends on |
| --- | --- | --- | --- |
| 1 | `Barcode\Code128` | Encodes a string to a list of bar widths (set B, with start and stop and a check symbol); returns an error for unsupported characters | none |
| 2 | `Barcode\Ean13` | Validates 13 digits and the check digit; encodes to bar widths | none |
| 3 | `Barcode\Svg` | Draws a bar list as inline SVG with a quiet zone | 1, 2 |
| 4 | `Layouts\Table` | The sheet-size table: page, grid, cell, margins; one roll row | none |
| 5 | `Labels\Source` | Reads name, SKU, price and GTIN from products and variations; never writes | WooCommerce |
| 6 | `Labels\Builder` | Turns picked rows and counts into label data, applying the cap | 3, 4, 5 |
| 7 | `Print\Page` | The print-styled page: grid, `@page` CSS, offset, and the layout's image (v0.3) | 4, 6 |
| 8 | `Print\Calibration` | The calibration page | 4 |
| 9 | `Admin\Picker` | The Print labels screen: search, counts, options | 5, 6 |
| 10 | `Admin\BulkAction` | The bulk action on the product list (classic and HPOS-free; products only) | 9 |
| 11 | `Admin\Settings` | Per-user layout, per-layout offsets, defaults | 4 |
| 12 | `Lifecycle` | Requirement check, uninstall | WordPress |
| 13 | `Privacy` | Personal-data exporter, eraser and privacy-policy text for `perflabels_prefs` (§13) | 11 |
| 14 | `Admin\Diagnostics` | The Copy diagnostics block and the Site Health → Info section | 4, 11 |
| 15 | `Barcode\Code39` (**v0.2**) | Encodes a string to a list of bar widths with start and stop characters; returns an error for unsupported characters (F7) | none |
| 16 | `Barcode\Upca` (**v0.2**) | Validates 12 digits and the check digit, or accepts a 13-digit number that starts with 0; hands the 13 digits to `Barcode\Ean13` (F8) | 2 |
| 17 | `Layouts\Custom` (**v0.3**) | Stores, validates, adds, replaces and deletes owner-made sheet sizes (option `perflabels_custom_layouts`, ids `custom-<n>`, at most 20); `Layouts\Table` merges them after the built-ins | 4 |
| 18 | `Admin\LayoutEditor` (**v0.3**) | The "Custom sheet sizes" section on the Print labels screen and the `perflabels_layout_save` and `perflabels_layout_delete` actions (manage_woocommerce) | 17 |
| 19 | `Admin\Logo` (**v0.3**) | The "Image on the labels" control on the Print labels screen, `Logo::id()`, and the `perflabels_logo` action (manage_woocommerce); one attachment ID per layout from the media library | 17 |
| 20 | `Barcode\Gs1128` (**v0.3**) | Validates a GTIN-8, -12, -13 or -14 and its check digit, pads it to 14 digits and encodes GS1-128 with AI (01) on `Barcode\Code128` (set C, FNC1) via `Code128::widths()`; gives the human-readable `(01) ` line | 1 |

`Barcode\Svg` (3) also draws components 15 and 16; `Layouts\Table` (4) gains the new roll rows (F9). No other component changes.

**Data:**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Last layout, show price, barcode type, barcode source | user meta `perflabels_prefs` | A4 default layout, price off, Code 128, SKU | Yes |
| Image per layout | option `perflabels_logos` (layout id → attachment ID) | none | Yes, unless kept |
| Offsets per layout | option `perflabels_offsets` (layout id → x, y in mm) | 0, 0 | Yes |
| Add the check digit | within `perflabels_prefs` | off | Yes |
| Use capitals for Code 39 | within `perflabels_prefs` | off | Yes |
| Custom sheet sizes | option `perflabels_custom_layouts` | none | Yes, unless kept |
| Keep print settings when the plugin is deleted | option `perflabels_keep_data` (`'1'` when ticked, absent otherwise; not autoloaded), a box in the printer offset form | off | Yes, unless ticked |

No custom tables, no cron, no transients, no post meta of ours. Nothing is written to products.

**Sheet-size table.** The code holds one table; the first version has: A4 3×8 (63.5×34.3 mm), A4 2×7 (99.1×38.1 mm), A4 4×11 (48.5×25.4 mm), US Letter 3×10 (66.7×25.4 mm), US Letter 2×5 (101.6×50.8 mm), and one roll of 50×25 mm. **These are starting values to verify against the makers' published templates before release** (§15 item 3); a test asserts that each row's cells fit the page.

**Hooks and REST:** no REST route. Screens post to `admin-post.php` with a nonce; custom sheet sizes use the actions `perflabels_layout_save` and `perflabels_layout_delete`; the image per layout uses `perflabels_logo`. Filters: `perflabels_layouts` (add or change rows; the table is validated), `perflabels_label_data` (the data of one label), `perflabels_barcode_source` (which value is encoded), `perflabels_max_labels` (the cap, never above 2000).

**Admin UI:** one submenu "Print labels" under WooCommerce, and the bulk action. The print page opens in a new tab and has a toolbar (hidden in print) with Print and Back. Empty state: F6.

**Component → flows map** (QUALITY.md §8, item 6):

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Barcode/*` | F3 | administrator |
| `src/Layouts/Table` | F2, F4, F5 | administrator, shop_manager |
| `src/Labels/Source`, `Builder` | F1, F3, F4, F6 | administrator, shop_manager |
| `src/Print/Page`, `Calibration` | F4, F5 | administrator, shop_manager |
| `src/Admin/Picker`, `BulkAction`, `Settings`, `LayoutEditor` | F1, F2, F5, F6 | administrator, shop_manager |
| `src/Lifecycle` | §14 | administrator |
| `src/Privacy` | §13 | administrator |
| `src/Barcode/Code39` (**v0.2**) | F7 | administrator, shop_manager |
| `src/Barcode/Upca` (**v0.2**) | F8 | administrator, shop_manager |
| `src/Barcode/Gs1128` (**v0.3**) | F3 | administrator, shop_manager |

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page (active vs inactive) | +0 queries, 0 bytes of our code (PR gate); time recorded, judged nightly | QUALITY.md §5 |
| Product list with the bulk action | +0 queries; no script beyond the action's own markup | a test counting queries |
| Print page of 500 labels | ≤ 6 queries plus one query per 100 products read (batched), ≤ 3 MB of HTML | a test on that request; time judged nightly |
| Picker screen | ≤ 15 queries on the large fixture | a test |
| Encoder | 500 barcodes in under 200 ms of PHP time | a PHPUnit benchmark recorded nightly, not a PR gate |
| Background work | none | |
| **v0.2:** print page of 500 labels with Code 39 or UPC-A | same as the 500-label row above: no more queries, no more HTML than Code 128 beyond the bars | the same test, run for each barcode type |
| **v0.2:** encoder | 500 Code 39 and 500 UPC-A barcodes each under 200 ms of PHP time | the same benchmark, recorded nightly |

## 11. Compatibility

- Versions: `research/PRODUCTION_PROFILE.md` floors and matrix.
- Runs alongside: WooCommerce with any theme (the print page uses no theme); EAN for WooCommerce and the WooCommerce GTIN field as a barcode source (§15 item 2); admin-menu plugins.
- Multisite: supported per site; network activation behaves as activation on each site.
- Block editor, classic editor: the product list screen only; no shortcode, block or widget.
- WooCommerce: HPOS is irrelevant (products only) and declared compatible; the Cart and Checkout blocks are not touched.

## 12. Tests that prove it

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1, P2 | PHPUnit `NoPaidGateTest` | Every feature works with no key or account |
| F3, Must never 2 | PHPUnit `Code128Test` with a table of known strings and their bar patterns (including the check symbol), and unsupported inputs | Bars equal the published pattern; unsupported input returns an error |
| F3 | PHPUnit `Ean13Test` (known GTINs, wrong check digit, 12 and 14 digits) | Bars equal the published pattern; invalid input refused |
| F3 | PHPUnit `SvgTest` | Quiet zone present; no external reference in the SVG |
| F2, F4 | PHPUnit `LayoutsTest` | Every row's grid fits its page; CSS matches the table |
| F4 | PHPUnit `BuilderTest` | Cap applied; page break after the cell count; leftover count stated |
| F1, Must never 1 | PHPUnit `NoWriteTest` | Product meta, price, stock are identical before and after |
| F1, F6 | Playwright `labels-flow.spec` | Bulk action opens the picker; counts; empty state; print page renders |
| F1 | PHPUnit `CapabilityTest` | Refused without `edit_products` and without a nonce |
| F5 | PHPUnit `OffsetTest`; manual check recorded in the PR | Offsets in the CSS; clamped. A printed calibration page on each listed sheet is checked once before release |
| P3, F3 | PHPUnit `SourceTest` | Name, SKU, price, GTIN read; price follows the shop's tax display |
| Must never 3 | PHPUnit `NoRequestTest` | No outbound request on any screen |
| §14 | PHPUnit `LifecycleTest` | Uninstall removes the option and user meta |
| F7 (**v0.2**) | PHPUnit `Code39Test` (known strings and bar patterns with start and stop, unsupported characters, empty, lowercase with and without the box) | Bars equal the published pattern; unsupported input returns an error |
| F8 (**v0.2**) | PHPUnit `UpcaTest` (known numbers, wrong check digit, 11 and 13 digits, a 13-digit number that does not start with 0) | Bars equal the EAN-13 pattern with a leading zero; invalid input refused |
| F7, F8 (**v0.2**) | PHPUnit `SvgTest` extended | Quiet zone present and no external reference for both new types |
| F9 (**v0.2**) | PHPUnit `LayoutsTest` extended | Each new roll row fits its page; CSS matches the row; a removed layout falls back to the default |
| Must never 3 (**v0.3**) | PHPUnit `PrintPageTest` extended; Playwright `labels-flow.spec` | The layout's image starts every cell, only when stored on this site; none, deleted, non-image or off-site draws nothing; 500 labels stay in budget; the image loads |
| F3 (**v0.3**) | PHPUnit `Gs1128Test` (known GTIN-8, -12, -13 and -14 bar patterns, 134 modules, `text()`, empty, characters, length, check) and `Code128Test::widths()` | Bars equal the published pattern; invalid input refused with a reason |
| F3 (**v0.3**) | PHPUnit `PrintPageTest` extended, `BuilderTest::test_gs1128` | A GS1-128 label prints the (01) line in place of the SKU; a label without bars prints its message; 500 GS1-128 labels stay in budget |
| F7, F8, F9 (**v0.2**) | PHPUnit `CapabilityTest` extended; `NoWriteTest` and `NoRequestTest` run with each new type | Refused without `edit_products`; no write and no outbound request |
| F7, F8, F9 (**v0.2**) | Playwright `labels-flow.spec` extended | Each new type and roll row can be chosen and the print page renders; the empty and error messages show |

Edge cases to test: a SKU of 1 character and of 80 characters; a SKU with spaces and with `~`; lowercase; a name with emoji or right-to-left text; a price of 0; a variable product with 30 variations; a count of 0 or 1000 (clamped 1 to 999); a user without a SKU anywhere; a layout filter that returns an invalid row (ignored); multisite.

## 13. Privacy, security and outside connections

- **External requests:** none. No fonts, scripts or images from outside. No telemetry.
- **Personal data:** none stored beyond a user's own layout choice in user meta (removed on uninstall; WordPress's user export and erase cover user meta only where registered, so an exporter and eraser are registered for `perflabels_prefs`).
- **Security:** capability `edit_products` (print) and `manage_woocommerce` (offsets); a nonce on every post; counts and offsets cast and clamped; all label text escaped on output; the SVG is built from numbers only, never from user text.

## 14. Install, upgrade, deactivate, uninstall

- **Install:** a requirement check that shows a notice on the Plugins screen and does nothing else when WooCommerce is missing or older than the header's `WC requires at least` (11.2). Nothing is created.
- **Upgrade:** option and meta keys never change name; a later version adds, never renames.
- **Deactivate:** nothing to clean; data is kept.
- **Uninstall:** removes `perflabels_offsets`, `perflabels_custom_layouts`, `perflabels_logos` (never the attachments), `perflabels_keep_data` and the user meta `perflabels_prefs`, unless "Keep print settings when the plugin is deleted" is ticked. Multisite: each site follows its own box; the user meta (network-wide) is kept if any site's box is ticked. Products are never touched.

## 15. Open questions

1. Whether the SVG should be shown in the preview with the same CSS as print. Resolved by the developer in the first PR.
2. Whether the current WooCommerce release provides a GTIN field, its meta key and getter, and how EAN for WooCommerce stores its number. The developer checks and records it in the issue's Decisions block; if found, "GTIN" becomes a barcode source (F3), else SKU only.
3. The sheet-size table values (§9) against the makers' published templates, and which sizes to ship. The developer verifies and records them.
4. Whether a "Keep data on uninstall" box is worth it. Provisional (planner, 2026-12-26, #25): yes, a box in the printer offset form, off by default (§9 Data, §14).
5. Whether UPC-A is added as EAN-13 with a leading zero. The developer decides with a test table.

**v0.2 questions:**

6. **v0.2:** The exact roll sizes to add in F9. Starting values 40×30 mm and 100×50 mm, one label per page, to be checked against the makers' published sizes like §15 item 3. The developer verifies and records them.
7. **v0.2:** The Code 39 character table and whether a check character is wanted (none is specified here). The developer cites the edition in the test file.
8. **v0.2:** Which GS1 symbol "GS1" means in the parity table. Answered (#93): GS1-128 with application identifier (01) GTIN only, v0.3 (§7).
9. **v0.2:** Item 5 is answered for v0.2: UPC-A is added (F8), as its own component that reuses the EAN-13 encoder.

## 16. Sources

- Factory `research/performant-product-labels.md`: plugin API data and review lists, 2026-12-25.
- [Barcode Generator & Label Printing](https://wordpress.org/plugins/a4-barcode-generator/), [EAN for WooCommerce](https://wordpress.org/plugins/ean-for-woocommerce/), [Barcode Generator for WooCommerce](https://wordpress.org/plugins/barcode-generator-for-woocommerce/), [WebToffee](https://wordpress.org/plugins/print-invoices-packing-slip-labels-for-woocommerce/): plugin pages, 2026-12-25.
- Code 128 (ISO/IEC 15417) and EAN-13 (GS1 General Specifications): the encodings the tests' known values come from; the developer cites the edition in the test file.
