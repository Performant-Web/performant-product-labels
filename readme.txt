=== Performant Product Labels for WooCommerce ===
Contributors: performantweb
Tags: barcode, labels, woocommerce, sku, print labels
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
WC requires at least: 11.2
WC tested up to: 11.4.1
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Print product and shelf labels with name, SKU, price and a barcode on common label sheets, from your browser. No account, nothing sent anywhere.

== Description ==

Barcode labels for WooCommerce products, printed from your browser on the sheets and rolls you already own. It is a WooCommerce barcode generator and product label printing tool that runs on your own site.

Pick products from the list or search for them, choose how many labels each product gets (a count per product, or one per unit in stock), then pick a sheet size. Each label shows the product name, its SKU, an optional price, and a barcode. The default is a SKU barcode in Code 128; you can choose EAN-13, UPC-A, Code 39 or GS1-128, and build the barcode from the SKU or from the product's GTIN. Press Print and the labels open in a print-ready page.

Sheet sizes included:

* A4, 3 × 8 (63.5 × 34.3 mm)
* A4, 2 × 7 (99.1 × 38.1 mm)
* A4, 4 × 11 (48.5 × 25.4 mm)
* US Letter, 3 × 10 (66.7 × 25.4 mm)
* US Letter, 2 × 5 (101.6 × 50.8 mm)
* Roll, 50 × 25 mm (one label per page)
* Roll, 40 × 30 mm (one label per page)
* Roll, 100 × 50 mm (one label per page)

Check the sizes against your label maker's template before you buy sheets, and use the Calibration page (below) to line the printout up with your sheets.

What it never does: it does not write to your products, it does not send anything anywhere, and it does not need an account or an API key.

== Installation ==

1. Install WooCommerce 11.2 or newer, then install and activate Performant Product Labels for WooCommerce.
2. Go to WooCommerce → Print labels.

= How to line up your labels =

Labels rarely print exactly where the outlines are on your sheet. Set a one-time offset for each sheet size:

1. On the Print labels screen, choose your layout.
2. Open the Calibration page from the "Printer offset for this layout" box. It prints one sheet of outlines with a 1 mm ruler.
3. Print the Calibration page on plain paper at 100% scale.
4. Hold it over a label sheet against a light, and measure how far the outlines are off with the 1 mm ruler.
5. Enter the horizontal and vertical offset in millimetres, from −10 to +10 in steps of 0.1 mm. Right and down are positive.
6. Press "Save offsets", then print a test label sheet and check it again.

== Frequently Asked Questions ==

= Which barcodes does it make? =

Five types: Code 128, EAN-13, UPC-A, Code 39 and GS1-128. Code 128 and Code 39 take any SKU or GTIN whose characters they can hold; Code 39 prints lowercase letters only if you tick "Use capitals for Code 39", which turns them into capitals. EAN-13 needs a 13-digit number, or 12 digits with "Add the check digit (EAN-13 and UPC-A)" ticked, which completes the check digit for you. UPC-A needs 12 digits (or 11 with that box ticked), or 13 digits that start with 0. A label whose number does not fit its barcode type prints no bars and says why. GS1-128 prints a GTIN (8, 12, 13 or 14 digits with a correct check digit) with application identifier (01), and shows "(01) …" under the bars; any other value prints no bars and says "Barcode not possible: not a valid GTIN for GS1-128". QR codes are not included.

= Where does the GTIN come from? =

From WooCommerce's own GTIN field on each product. Choose "GTIN" under "Barcode source" to print it instead of the SKU. The plugin reads the field and does not change it.

= Can I add my own sheet size? =

Yes. On WooCommerce → Print labels, open "Custom sheet sizes" near the bottom of the screen (shop managers and administrators see it). Enter the page size, grid, label size, margins and gaps in millimetres, then press "Add sheet size"; it appears in the Layout list. You can keep up to 20 custom sizes, and edit or delete them from the same section. The calibration page and printer offset work for them like for any other layout.

= Can I put my logo on the labels? =

Yes. Upload the image to your media library, then on WooCommerce → Print labels enter its ID under "Image on the labels" for the layout you print with and press "Choose image". It is printed at the top of every label. The image must be stored on this site; if your media is served from another host, the labels are printed without it and the print page says so.

= What is stored? =

Each user's last choices (layout, options and the Print labels screen settings) in that user's profile, and the printer offsets for each layout. Nothing is stored on products.

= What happens when I delete the plugin? =

Deleting the plugin removes its printer offsets and each user's print preferences. If you tick "Keep print settings when the plugin is deleted" first, those are kept. On a multisite network each site follows its own tick box, and a user's print preferences are removed only when no site keeps them. Products are never changed.

= How do I get help? =

Open the Print labels screen, expand "Copy diagnostics", and paste that block into your support request. It lists the facts we need about your site and is not sent anywhere by the plugin.

== Changelog ==

= 0.1.0 =
* The image chosen for a layout is now printed at the top of every label (images stored on this site only).
* Added a "Custom sheet sizes" section on the Print labels screen to add, edit and delete your own sheet sizes.
* Added an "Image on the labels" choice per sheet size on the Print labels screen (the image is printed in a later release).
* Added two roll sizes: 40 × 30 mm and 100 × 50 mm.
* Added UPC-A as a barcode type; "Add the check digit" now also completes 11-digit UPC-A numbers.
* Added GS1-128 (application identifier 01, GTIN only) as a barcode type, with its (01) text line.
* Added Code 39 as a barcode type, with an optional box to print lowercase SKUs in capitals.
* Right-to-left and emoji product names take their own text direction on the print page and are cut with an ellipsis inside their label; the sheet grid stays physical in right-to-left sites.
* Added the WooCommerce → Print labels screen: search, pick, count, options and Print.
* Added a "Print labels" bulk action on the product list, which opens the Print labels screen with the selected products.
* Added a notice on the Plugins screen, and nothing else, when WooCommerce is missing or older than 11.2.
* Deleting the plugin removes its printer offsets and print preferences, unless "Keep print settings when the plugin is deleted" is ticked.
* Added a personal-data exporter, an eraser and suggested privacy-policy text for each user's label printing preferences (Tools → Export and Erase Personal Data).
* Added a Copy diagnostics block on the Print labels screen and a Site Health → Info section. Nothing is sent anywhere.
