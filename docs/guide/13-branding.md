# 13 · Branding a product

A new product made from Bootbox shows Bootbox's box until it is branded. Branding is five things, and the first three are one command in each app: `npm run brand` in `web/` and in `phone/`. Each part keeps its own `brand/` folder and the brand step writes only there (and into the pictures), so an app taken alone still brands itself, and no platform file carries a product's brand: Bootbox's later changes to those files apply to it as they are.

| What | Where it lives | Made by |
| --- | --- | --- |
| The **mark**: sidebar, sign-in, get-the-app page, the loading curtain, "update required" | `web/brand/mark.svg` and `phone/brand/mark.svg` (the same file) → each app's `brand/mark.ts` | `npm run brand` in each app |
| The **icons**: browser tab, the phone's launcher icon, its splash (light and dark) | `web/public/favicon.svg` and `api/public/favicon.{svg,ico}` (the web app's step, when the API is beside it); `phone/public/{icon,splash,splash-dark}.png`, `favicon.ico` (the phone's) | `npm run brand` in each app |
| The **name** and the **accent** | `shell.brand` in `web/src/app/i18n/locales/en/shell.json`; `accent` in `api/brand/brand.json`, `web/brand/brand.json` and `phone/brand/brand.json` (the same value) | `new_product.py` (or by hand) |
| The **default accent's tokens**: the first paint and the boot curtain | each app's `brand/brand.css` (imported after `tokens.css`); the web's `brand/boot.json`, which the build puts into `index.html`; the phone's `brand/splash.json` (the start's curtain colors, read by `config/mobile-splashscreen.php`) and where the app grows in from (`brand/start.json`, written into `brand/brand.css`) | `npm run brand` in each app |
| The **sign-in panel**: a picture, a headline, three points; and the sign-in field's example (`placeholder`) | `web/src/modules/auth/pages/BrandPanel.vue`, `locales/{en,sw}/brandPanel.json` | by hand |
| The words the product uses for things (the get-the-app text, the emails' footer) | the locale files | by hand |

## The mark

`brand/mark.svg` (in each app) is one SVG with a `viewBox`, drawn in `currentColor` (the ink; the tile behind it sets the color). A cut-out is a `<mask>`, never a second color, so the mark works on any background. Start with `python3 tools/new-product/new_product.py --mark my-mark.svg …`, or replace the file later.

```
cd web && npm run brand              # after npm ci; Playwright only for the API's favicon.ico
cd ../phone && npm run brand         # after npm run setup: Playwright draws the icon, the splash and the start
```

With both apps in one repository, a web test fails when the two `brand/mark.svg` differ: change both. Each step reads the mark, the product's name and its default accent, then writes every file in the table above (the icon is the mark in white on the accent, the splash is the loading curtain as a picture, so the app's first frame and the splash match). **Run it whenever the mark, the name or the accent changes and commit what it wrote.** Without it a phone shows the old name on the splash, because a picture cannot be renamed by text.

## The accent (P41, P46)

The product's default accent is a preset (`teal`, `blue`, `violet`, `rose`, `amber`, `slate`) or **any color** as `#rrggbb`:
`new_product.py --accent '#166445'` writes it as `accent` in each part's `brand/brand.json` (the API's
`OrganizationSettings::defaultAccent()` and each app's `DEFAULT_ACCENT` read it there), and a test fails when they
differ. New organizations get it. `npm run brand` then works out its tokens (dark shade, button text, curtain pairs) and
writes them into `brand/`, where the app paints before any organization is known.

Each organization's owner can change it in Settings › Brand color (the `AccentPicker`): a preset or any color. One
color is picked, the light-theme primary; everything else is derived, and a color too light for white button text is
darkened until it passes (the picker says *Adjusted for readability*, before → after), never refused. The API runs the
same derivation (`AccentTokens.php`, the web's `accentCore.ts`; both are tested against the kit's
accent vectors, copied into `api/tests/fixtures/` and `web/tests/unit/fixtures/` with the kit version in the name) and stores `accent` with `accent_tokens`, which every client paints.

## How the sign-in looks (P181)

A product chooses among the kit's sign-in layouts, and every sign-in screen follows: sign in, the two-step code and its setup, a forgotten and a new password, an invitation, choosing an organization. All of it is optional.

`sign_in` in `web/src/product/settings.json` (chapter 9): <!-- guide-paths: allow (a product's own file) -->

| Setting | Values, the default first |
| --- | --- |
| `layout` | `right` or `left`: the form beside the brand panel; `center`: the form alone in the middle; `card`: the same on a see-through card |
| `ground` | behind a centered form: `brand` (the brand color) or `plain` (the page's own background) |
| `line` | the product's line drawing: `foot` (thin, at the foot of the screen), `fill` (large, behind everything) or `off` |

The drawings are files in `web/brand/`, each one SVG in `currentColor`; `npm run brand` refuses one with colors, images, links or a script of its own: <!-- guide-paths: allow (a product's own file) -->

- `wide-logo.svg`: the whole name as a drawing, in place of the mark and the name at sign-in.
- `line-foot.svg`, and `line-fill.svg` for the large one (without it the thin one is used).

`mark_scale` in `web/brand/brand.json` (1 to 1.5) draws the mark larger in every square, for a mark wider than it is high; run `npm run brand` after changing it, for the boot curtain.

A centered form has no brand panel, so `BrandPanel.vue` and a module's `signIn.brand` do not show; the product's `subtitle` stands under the logo instead. On the brand color every token becomes the ground or its text color (`si-ink` in `base.css`), so a sign-in screen or field uses the tokens only: a color of its own could not be read on every brand color.

## Your own curtain loader (P114)

By default the loading curtain shows a spinning ring around the mark. A product may bring its own picture of its work instead: put `brand/loader-page.svg` (shown at 56px on the way into and out of the app and between organizations, square) and, optionally, `brand/loader-boot.svg` (the first load and the phone's splash, up to 150px wide; without it the page loader is used) in `web/brand/`, then run `npm run brand` there. It writes them into `brand/loader.ts` and `brand/boot.json` (the build puts the boot curtain into `web/index.html`); `ProductLoader` shows them on the page curtain. <!-- guide-paths: allow (a product's own pictures) -->

A loader draws in **one color**: `currentColor` (the curtain's text) and its opacities, with details cut out in `var(--cut)`, which is set to the curtain color. No other colors, images, links or script (the brand step refuses them), so the curtain keeps its contrast for any brand color an organization picks. Its motion is CSS inside the SVG (the boot curtain is plain HTML painted before the app runs), and it stops under reduced motion. Remove the files and run `npm run brand` again to go back to the ring.

## What a product owns

Every part's `brand/` folder (what it holds and what `npm run brand` writes there), `BrandPanel.vue` and `brandPanel.json`. When taking a later Bootbox (chapter 9) leave them out of the patch, so Bootbox's own neutral ones never replace a product's: chapter 9's command already does. Everything else about the sign-in page (the form, the steps, the layouts, the theme menu) stays Bootbox's. A product module may instead draw the whole picture side itself, in the `signIn.brand` named place, without owning `BrandPanel.vue`; it adds to the form with sign-in fields and the `signIn.below` place (chapter 2, "Changing the shell").

## Checks

`web/tests/unit/brandMark.spec.ts` fails when `brand/mark.ts` or the curtain logo does not match the web's `brand/mark.svg`, the curtain names another product, the phone's mark beside it differs, or a platform file carries the brand again; `phone/ui/tests/unit/brandMark.spec.ts` checks the phone's the same way, so a changed mark or name without a rebuild does not get merged. The API's `OrganizationAccentTest` fails when the three `brand.json` name different accents.
