# #241: what an admin table does at 390 before and after the width floor

**These are not frames of the running console.** They come from a harness that loads this branch's
`admin-web/src/core/theme/index.css` unchanged and the panels' own markup (the same
`admin-card > admin-table-wrap > admin-table` structure and the same cell contents the panels render),
opened in Chrome at a 390 and a 1440 viewport. It exists because the browser journey runs in CI, not
in the environment this change was written in, and a CSS change with no pixels behind it is a claim
with nothing under it. The app's own journey frames follow in a separate pull request from the run at
the merged head, per the rule that evidence commits do not move a reviewed head.

The card is 371px wide at a 390 viewport, so the table box is 337px. "Overflow" is
`wrap.scrollWidth - wrap.clientWidth`, the distance the box can actually scroll.

## The survey the owner asked for: two tables that carry no `.admin-table-wide` floor

| table | columns | before: table / overflow / row height | after: table / overflow / row height |
| --- | --- | --- | --- |
| Shipments (`ShipmentsPanel`) | 4 | 351 / 14 / 80 | 455 / 118 / 61 |
| Orders (`OrdersPanel`) | 7 | 503 / 166 / 103 | 805 / 468 / 61 |

The 14px on the shipments table is the whole of #241: the box scrolled by less than a character, so
the last header read as cut rather than as a column to scroll to, and every cell paid for the fit.
`ORD-RBA2J7` was split over two lines and `15 Dec 2026, 17:51` over three.

## The rest of the console's tables, after the rule

| table | columns | before: table / overflow | after: table / overflow |
| --- | --- | --- | --- |
| Stock by product (`StockPanel`) | 7, first column pinned | 478 / 141 | 590 / 253 |
| Shipment costs (`ShipmentCostsPanel`) | 4 | 337 / 0 | 418 / 81 |
| Operating expenses (`OperatingExpensesPanel`) | 5 | 380 / 43 | 502 / 165 |
| Draft catalog (`DraftCatalog`, 46rem floor) | 7 | 690 / 353 | 690 / 353 |

The stock table already asked for this on its first cell with the `whitespace-nowrap` utility, so its
cells did not shred; the rule only stops the same happening to the columns beside it.

## The cost, stated plainly

The shipment costs table fit in the box at 390 before this change and now scrolls 81px. It fit by
wrapping its `Recorded` moment onto three lines. That is the trade the rule makes everywhere: a
column's content is shown whole and the box scrolls, rather than the content breaking to fit.

## At 1440 nothing changes

Every table measured 1331px inside a 1331px box with 0 overflow, before and after: the floor is only
reached when the box is narrower than the content. `shipments-after-1440.png` and
`orders-after-1440.png` show the tables at that width.

## Why `max-content` and not the 46rem floor

`.admin-table-wide` is 46rem, calibrated for the catalog's long names. Applied to the shipments table
it measures 690px in the 337px box, 353px of scroll, for content that needs 118. A per-table opt-in
would also leave every future table to remember it; the floor on `.admin-table` is the version a new
table cannot forget.
