# The approved storefront design, 2026-12-13

The storefront design was approved on 2026-12-13. These images are that design.

The static prototype behind them was built outside this repository, in a working copy,
and was not retained: it was never committed, and the directory it lived in no longer
exists. It is not recoverable from git, because nothing about it ever entered git. The
research note that went with it was not committed either. What survives is the twelve
screenshots it produced and `render.mjs`, the script that produced them.

So the design now lives in two places, and they are meant to agree:

- **the implementation**, under `customer-web/src/`, which is the authority;
- **these images**, which are the approved look the implementation is checked against.

Where the two differ, the implementation is right and the image is out of date. These
files are a record, not a specification, and nothing should be rebuilt from them.

## What is here

`home`, `listing`, `product`, `cart`, `checkout` and `confirm`, each at 1440 and 390,
as approved. `render.mjs` is the script that took them; it reads a `prototype/`
directory that no longer exists, so it is kept for the record and does not run.

## The two 390 images that are wider than 390

`home-390.png` is 439 pixels wide and `listing-390.png` is 487, while the other four
390 images are exactly 390. That is the prototype's own doing, not a slip in the
capture: both pages overflowed horizontally at a 390 viewport, and a full-page
screenshot is as wide as the page's scroll width, so the extra pixels are content the
prototype had pushed off the screen. The clipped right edge of the top bar in both
images is that overflow. The four screens that fit exactly are `product`, `cart`,
`checkout` and `confirm`. The images are kept as they were taken, not re-cropped.

The implemented screens did inherit it for a while, and that is worth knowing before
comparing the two: the storefront's own 390 captures measured 536 pixels wide, on the
same two screens, until the header was fixed on 2026-12-13 (#125). So the sideways
scroll in these images was a defect the prototype and the implementation shared, and
the fix landed on the implementation only.

## What the reference research found

Restated on 2026-12-13 from the sites it was read from, since the note itself was not
kept. Each point is what the design took from that source:

- **Pack size belongs in the card's title line.** A case of wipes and a single pack look
  the same in a photograph, so the size carries the meaning
  (techcelerant.com/case-studies/rb-medical-supply-ecommerce-website).
- **No minimum order, a stated delivery window, and a trust mark** are what a clinic
  buyer checks first (michaelwalsh.design/case-studies/normedica-medical-supplies-e-commerce-website).
- **A card carries pack, attributes and both prices**, and repeat buyers want a way in
  by code (makdigitaldesign.com/medical-supplies-web-design-company).
- **Application, then type, then specification** is how a catalogue narrows, with
  certifications as their own section (mettevo.com/projects/boston-med-supply).
- **Category tiles with counts** are the local convention
  (dentacarts.com, bibodent.com, ntc-egypt.com), and one local site that is a contact
  page rather than a catalogue (onetradegy.com/products.html) is why the shop is a
  catalogue first.
