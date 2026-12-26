# Roadmap

**Now: v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: `Barcode\Code128`, `Barcode\Ean13`, `Barcode\Svg` with PHPUnit on known codes. Milestone 2: `Layouts\Table`, `Labels\Source`, `Labels\Builder` with the cap and the no-write test. Milestone 3: `Print\Page` and `Print\Calibration`. Milestone 4: `Admin\Picker`, `Admin\BulkAction`, `Admin\Settings`. Milestone 5: `Lifecycle`, Site Health, Copy diagnostics, the multisite and uninstall suites (§14).

**Then: v0.2** (the **v0.2** rows and features in SPEC §4, §7, §8 F7 to F9). v0.2 issues do not wait for a v0.1 release (Mike, 2026-12-25); they wait only for the component they build on.

**v0.2 build order:** Milestone 6: `Barcode\Code39` with PHPUnit on known codes, then F7 in the picker's barcode type select (needs milestones 1 and 4). Milestone 7: `Barcode\Upca` on top of `Barcode\Ean13`, then F8 (needs milestones 1 and 4). Milestone 8: the new roll rows in `Layouts\Table` and F9 (needs milestone 2). The extended tests in SPEC §12 ship with each milestone.

**Next:** feedback from the first users, then the items under "Later still" in SPEC §7 once Mike has decided them, then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships).
