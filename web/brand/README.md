# The web app's brand

`mark.svg` is the product's mark, drawn in one ink: use `currentColor` for it (and a mask, not a second color, for a
cut-out). Everything in the web app that shows the mark is made from this one file:

```
npm run brand
```

`brand.json` holds the product's default accent (`accent`: a preset or a `#rrggbb`), the same as the API's
`brand/brand.json`. `npm run brand` writes into this folder only, and the favicon: the mark the components draw
(`mark.ts`), the default accent's tokens (`brand.css`, imported after `src/app/styles/tokens.css`), the boot curtain's
colors and logo (`boot.json`, which the build puts into `index.html`) and `loader.ts`, with the product's name
(`shell.brand` in `src/app/i18n/locales/en/shell.json`). With the API beside the web app (`../api`, which serves this
build), it also writes the API's favicon, and the API's accent must be the same. Change the mark, the name or the
accent, run it again, commit the result.

`loader-page.svg` and `loader-boot.svg` are optional: the product's own curtain loader, in place of the ring and the
mark (one color, `currentColor` and `var(--cut)`, motion as CSS inside the SVG, no script).

`wide-logo.svg`, `line-foot.svg` and `line-fill.svg` are optional too: the product's drawings for its sign-in, and
`mark_scale` in `brand.json` (1 to 1.5) draws the mark larger in its square (docs/guide/13-branding.md).

The phone app keeps its own copy of the mark in `phone/brand/` and draws its own pictures (`npm run brand` there). With
both apps in one repository, a test fails when the two marks differ.

A product owns `brand/` and `src/modules/auth/pages/BrandPanel.vue`: taking a later Bootbox leaves them alone
(docs/guide/9-starting-a-product.md).
