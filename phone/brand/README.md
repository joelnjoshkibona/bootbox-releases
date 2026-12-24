# The phone app's brand

`mark.svg` is the product's mark, drawn in one ink: use `currentColor` for it (and a mask, not a second color, for a
cut-out). Everything in the phone app that shows the mark is made from this one file:

```
npm run brand        # needs the interface's packages (npm run setup) for Playwright
```

`brand.json` holds the product's default accent (`accent`: a preset or a `#rrggbb`), the same as the API's
`brand/brand.json`. `npm run brand` writes into this folder and the pictures only: the mark the components draw
(`mark.ts`), the default accent's tokens and the opening (`brand.css`, imported after `ui/src/app/styles/tokens.css`),
the start's curtain colors (`splash.json`, which `config/mobile-splashscreen.php` reads), and the launcher icon
(`public/icon.png`), the splash (`public/splash.png`, `splash-dark.png`), the tab's `public/favicon.ico` and the start's
animations (`resources/animations/`), with the product's name (`shell.brand`). Change the mark, the name or the accent,
run it again, commit the result.

`start.json` is how the phone's start ends (P132): `"opening"` is where the app grows in from as the curtain opens,
`side`, `center`, `bottom` or `top` (from the side the mark stays until the circle passes it). The start itself is drawn
from the mark: a line icon (one color, `fill="none"`, only paths) plays its own parts, its first path drawing itself
and carrying the light while loading, the rest faint until pressed; any other mark plays with a turning ring.

The web app keeps its own copy of the mark in `web/brand/`; with both apps in one repository, a test fails when the two
differ. A product owns `brand/`: taking a later Bootbox leaves it alone.
