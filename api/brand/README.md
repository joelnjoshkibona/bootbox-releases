# The API's brand

`brand.json` is the product's own: `accent` is the accent a new organization gets, a preset (`teal`, `blue`, `violet`,
`rose`, `amber`, `slate`) or a color like `#166445`. The web and phone apps' `brand/brand.json` name the same one (a test
fails when they differ). `new_product.py --accent` writes all three. Taking a later Bootbox leaves this folder alone
(docs/guide/13-branding.md).
