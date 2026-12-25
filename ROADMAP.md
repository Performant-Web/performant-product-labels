# Roadmap

**Now: v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: `Barcode\Code128`, `Barcode\Ean13`, `Barcode\Svg` with PHPUnit on known codes. Milestone 2: `Layouts\Table`, `Labels\Source`, `Labels\Builder` with the cap and the no-write test. Milestone 3: `Print\Page` and `Print\Calibration`. Milestone 4: `Admin\Picker`, `Admin\BulkAction`, `Admin\Settings`. Milestone 5: `Lifecycle`, Site Health, Copy diagnostics, the multisite and uninstall suites (§14).

**Next:** feedback from the first users, then the **later** rows of the parity table, then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships).
