# Rollback

How to go back to an earlier version, and exactly what the plugin leaves behind. Each claim names the code that proves it.

## Going back to an earlier version

- **0.1.0 is the first release.** There is no earlier zip. To remove it, deactivate it and delete it (see below).
- **From 0.1.1 on,** keep the zip of the release you run now. To go back: deactivate the new version, delete it, then upload the previous zip under Plugins → Add New → Upload Plugin.
- **No data conversion is needed.** Option and user-meta names do not change between versions (SPEC §14), so an older version reads the same data. Products are never changed (`NoWriteTest`), so nothing has to be restored on them.
- **Choices the older version does not know fall back, and nothing is deleted.** An unknown barcode type is read as Code 128 (`Admin\Settings::clean_prefs`). A layout that is no longer in the table makes the screen select the default layout and show a notice (`Admin\Settings::layout_missing`, SPEC F9).

## What the plugin stores

| Where | Name | What it holds | Removed when the plugin is deleted |
| --- | --- | --- | --- |
| Option (not autoloaded) | `perflabels_offsets` | Printer offsets in millimetres, per layout | Yes, unless the "Keep print settings" box is ticked |
| Option (not autoloaded) | `perflabels_keep_data` | `1` when the "Keep print settings" box is ticked | Yes, unless the box is ticked |
| User meta, network-wide | `perflabels_prefs` | Each user's last print choices (layout, price, barcode type and source, check digit, Code 39 capitals) | Yes, unless any site on the network keeps its data |

Nothing else is stored: no custom tables, no scheduled events, no transients, no product or order meta, no files in the uploads folder. The plugin only reads products and WooCommerce's GTIN field.

## What deactivating does

Nothing is removed. There is no activation or deactivation hook (`performant-product-labels.php` and `src/` register none), so the stored data stays exactly as it was.

While the plugin is deactivated its hooks do not run. That includes the personal-data exporter and eraser (`Privacy::register`). If a user asks for an export or an erasure, run it before you deactivate.

## What deleting does

`uninstall.php` loads `Lifecycle::uninstall()` when the plugin is deleted, on PHP 8.0 or newer. On older PHP it does nothing and the data stays.

- **Single site:** `perflabels_offsets` and `perflabels_keep_data` are deleted, unless `perflabels_keep_data` is `1`, in which case both are kept along with the user meta.
- **Multisite:** each site follows its own "Keep print settings" box. The network-wide user meta `perflabels_prefs` is deleted only when no site keeps its data.
- **Products are never touched.**

`LifecycleTest` covers both single-site and multisite uninstall.

## Checks before a release

1. `uninstall.php` and `Lifecycle::uninstall()` still delete the three names in the table above.
2. No new option, user meta, table, cron event or transient has been added without a row in the table above.
3. The readme's "What happens when I delete the plugin?" answer still matches this file.
