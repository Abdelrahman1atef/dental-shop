# The picking screen, empty and with a pick on it

Four frames, two states. The empty state is #270's; the populated one is #271's, and it is the half the daily work
happens in.

- `admin-picking-empty-1440.png`, `admin-picking-empty-390.png` - the screen on a stack that has a catalogue and an
  owner and no orders, which is the state a shop that has never picked anything sees.
- `admin-picking-detail-1440.png`, `admin-picking-detail-390.png` - the same screen after one confirmed cash order had
  its pick started from it: the list row (pick #1, order #1, `قيد التجهيز`, the time, and `فتح`), and the detail view
  behind `فتح` with its facts, its two unit lines (`#1 2 بدون تشغيلة مخصص`, `#2 1 بدون تشغيلة مخصص`) each carrying
  `سجّل مشكلة` and `تخلَّ عن هذا السطر`, the allocate block and the pack button.

Both states are the app rendering a real API answer, not a stub. The populated pair was produced by the `E2E admin`
capture job at run `49810351472`, commit `691169ebbdbd463523547cbfbfec975da246cb7d`, from
`admin-web/e2e/picking-capture.spec.ts`. That job now photographs the empty state, runs
`php artisan picking:seed-preview`, then photographs the pick - which is why the two states can both be real
pictures of this screen rather than one being a stub's.

The seed is `App\Picking\PreviewPick`: one demo customer, cart, confirmed cash order for two SKUs of the preview
catalogue, its holds with no expiry, and the pick created through `PickCommandService` - the same call the admin
surface makes, so the frame cannot show a pick the API would refuse. `orders.seed_batch` marks it.
