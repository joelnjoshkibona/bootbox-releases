/*
 * Design system page data, extracted from the prototype (docs/design/prototype/src/parts_shell.js
 * DS_* constants and parts_helpers.js ACCENTS). The prototype page is the source of truth, so the two never drift:
 * change values there first, then here.  Demos live in ./demos/<Name>Demo.vue.
 */

export interface DsComponent {
  name: string
  ui: string
  tag: string
  specs: [string, string][]
  variants: string
  used: string
}

export const DS_TOKENS: { name: string; use: string }[] = [
  {
    "name": "background",
    "use": "Page and input surfaces"
  },
  {
    "name": "foreground",
    "use": "Primary text"
  },
  {
    "name": "canvas",
    "use": "App ground behind cards"
  },
  {
    "name": "card",
    "use": "Cards, table containers"
  },
  {
    "name": "popover",
    "use": "Menus, selects, toasts"
  },
  {
    "name": "primary",
    "use": "Brand blue: primary buttons, active states, focus"
  },
  {
    "name": "primary-foreground",
    "use": "Text on primary"
  },
  {
    "name": "secondary",
    "use": "Secondary buttons, soft badges"
  },
  {
    "name": "muted",
    "use": "Subtle fills, skeletons, tab track"
  },
  {
    "name": "muted-foreground",
    "use": "Secondary text, labels, icons"
  },
  {
    "name": "accent",
    "use": "Hover rows, active menu item"
  },
  {
    "name": "destructive",
    "use": "Delete, errors, voided"
  },
  {
    "name": "warning",
    "use": "Timers, violations, unpublished"
  },
  {
    "name": "border",
    "use": "Card and divider lines"
  },
  {
    "name": "input",
    "use": "Input borders, switch track"
  },
  {
    "name": "ring",
    "use": "Focus ring"
  }
]

export const DS_TYPE: { role: string; cls: string; px: string; w: number; use: string; sample: string }[] = [
  {
    "role": "Display",
    "cls": "text-2xl font-semibold tracking-tight",
    "px": "24 / 32",
    "w": 600,
    "use": "Sign-in heading, form title",
    "sample": "Customer Service Assessment"
  },
  {
    "role": "Page title",
    "cls": "text-xl font-semibold tracking-tight",
    "px": "20 / 28",
    "w": 600,
    "use": "Top of each admin page",
    "sample": "Kilima Retail forms"
  },
  {
    "role": "Section title",
    "cls": "text-lg font-semibold",
    "px": "18 / 28",
    "w": 600,
    "use": "Section headers, dialog titles",
    "sample": "Product knowledge"
  },
  {
    "role": "Card title",
    "cls": "text-sm font-semibold",
    "px": "14 / 20",
    "w": 600,
    "use": "Card and table headings",
    "sample": "Responses this week"
  },
  {
    "role": "Body",
    "cls": "text-sm",
    "px": "14 / 20",
    "w": 400,
    "use": "Default text, inputs, menu items",
    "sample": "Answer from memory. You cannot return to this section."
  },
  {
    "role": "Small",
    "cls": "text-xs",
    "px": "12 / 16",
    "w": 400,
    "use": "Helper text, meta lines, table subtext",
    "sample": "Edited 2h ago · Closes 31 Oct"
  },
  {
    "role": "Label",
    "cls": "text-[11px] font-semibold uppercase tracking-wider",
    "px": "11 / 16",
    "w": 600,
    "use": "Group headings, column labels",
    "sample": "Monitoring"
  },
  {
    "role": "KPI number",
    "cls": "text-2xl font-semibold tracking-tight tabular-nums",
    "px": "24 / 32",
    "w": 600,
    "use": "Stat cards (tabular figures)",
    "sample": "1,284"
  },
  {
    "role": "Mono",
    "cls": "font-mono text-xs",
    "px": "12 / 16",
    "w": 400,
    "use": "Permission codes, references, keys",
    "sample": "Logs.list · 01JA2K7XH9"
  }
]

export const DS_SPACE: [number, number][] = [
  [
    0.5,
    2
  ],
  [
    1,
    4
  ],
  [
    1.5,
    6
  ],
  [
    2,
    8
  ],
  [
    2.5,
    10
  ],
  [
    3,
    12
  ],
  [
    3.5,
    14
  ],
  [
    4,
    16
  ],
  [
    5,
    20
  ],
  [
    6,
    24
  ],
  [
    8,
    32
  ],
  [
    10,
    40
  ],
  [
    14,
    56
  ]
]

export const DS_RADIUS: [string, string, string, string][] = [
  [
    "rounded-sm",
    "calc(var(--radius) - 4px)",
    "~6px",
    "Checkbox, small chips"
  ],
  [
    "rounded-md",
    "calc(var(--radius) - 2px)",
    "~8px",
    "Buttons, inputs, menu items"
  ],
  [
    "rounded-lg",
    "var(--radius)",
    "~10px",
    "Dialogs, tab track, popovers"
  ],
  [
    "rounded-xl",
    "calc(var(--radius) + 4px)",
    "~14px",
    "Cards, KPI tiles"
  ],
  [
    "rounded-full",
    "9999px",
    "pill",
    "Status pills, avatars, switch"
  ]
]

export const DS_SHADOW: [string, string][] = [
  [
    "shadow-sm",
    "Cards at rest, inputs, buttons"
  ],
  [
    "shadow-md",
    "Hovered or active card"
  ],
  [
    "shadow-lg",
    "Menus, toasts, sheets"
  ],
  [
    "shadow-xl",
    "Dialogs, flyouts, phone frame"
  ]
]

export const DS_MOTION: [string, number | string, string, string][] = [
  [
    "Popover / menu open",
    120,
    "ease-out",
    "pop"
  ],
  [
    "Card activate",
    160,
    "ease-out",
    "expand"
  ],
  [
    "List reorder (FLIP)",
    180,
    "cubic-bezier(.2,.8,.2,1)",
    "move"
  ],
  [
    "Sheet slide",
    220,
    "cubic-bezier(.2,.8,.2,1)",
    "sheet"
  ],
  [
    "Dropdown expand",
    240,
    "cubic-bezier(.2,.8,.2,1)",
    "expand"
  ],
  [
    "Sidebar panel push",
    280,
    "cubic-bezier(.2,.8,.2,1)",
    "push"
  ],
  [
    "Card rise-in (stagger 40–60ms)",
    420,
    "cubic-bezier(.2,.8,.2,1)",
    "rise"
  ],
  [
    "Bars / meters grow",
    700,
    "cubic-bezier(.2,.8,.2,1)",
    "grow"
  ],
  [
    "Curtain close / open",
    "440 / 600",
    "cubic-bezier(.7,0,.3,1)",
    "curtain"
  ]
]

export const DS_BP: [string, string, string][] = [
  [
    "Base",
    "< 640",
    "Phone: one column, bottom action bars, tables become card lists, tabs full width on their own row, menu in a slide-out sheet"
  ],
  [
    "sm",
    "≥ 640",
    "Two-column card grids, table/card toggle appears, header shows more icons"
  ],
  [
    "md",
    "≥ 768",
    "Tables replace card lists in Responses, Users and Menu Management"
  ],
  [
    "lg",
    "≥ 1024",
    "Persistent sidebar (240px, 64px collapsed), builder tool rail, tabs centered in header"
  ],
  [
    "xl",
    "≥ 1280",
    "Three-column form cards, 2-column chart grid, 5 KPI tiles"
  ]
]

export const DS_Z: [string, number][] = [
  [
    "Sticky page header",
    30
  ],
  [
    "App header / sidebar",
    40
  ],
  [
    "Screens pill",
    45
  ],
  [
    "Dialogs, sheets",
    50
  ],
  [
    "Toasts",
    60
  ],
  [
    "Phone frame",
    80
  ],
  [
    "Chart tooltip",
    90
  ],
  [
    "Menus, selects (portal)",
    95
  ],
  [
    "Sidebar flyout",
    96
  ],
  [
    "Page curtain",
    120
  ]
]

export const DS_ICON: [number, string][] = [
  [
    12,
    "Inside badges and pills"
  ],
  [
    14,
    "Small buttons, meta lines"
  ],
  [
    16,
    "Default: buttons, menu items, inputs"
  ],
  [
    18,
    "Collapsed sidebar rail, tool rail"
  ],
  [
    20,
    "Page title tiles, empty states"
  ],
  [
    24,
    "Hero empty states, status circles"
  ]
]

export const DS_COMPONENTS: DsComponent[] = [
  {
    "name": "Document lines",
    "ui": "DocLines",
    "tag": "Forms",
    "specs": [
      ["Kinds", "sale (price, discount, VAT, total) · purchase (cost, VAT) · stock (quantities only)"],
      ["List", "read-only rows: columns when it fits, a card per line when not (measured on the component); no inputs in the list"],
      ["Row actions", "the row opens View; View, Edit and Delete on each row (Edit and Delete hidden when read-only)"],
      ["Modal", "View shows the line and its total; Add and Edit share one form: item (ApiSelect, Add only), quantity, unit price, discount, VAT, live total; the same item again adds to its line"],
      ["Delete", "a short confirm dialog naming the line; no YES gate, the line is an unsaved change of the document"],
      ["Price", "from the product's price source (priceOf); overriding needs a permission; a changed price is marked"],
      ["Lots", "lots: true puts lot picking in the line form, filled oldest first (FIFO), changeable"],
      ["Totals", "subtotal, discount, VAT, total under the list (they move); currency prop for the label"],
      ["VAT beside", "vatBeside: each line shows its amount before VAT and its own VAT; totals read total before VAT, VAT, total"],
      ["No VAT", "noVat: no VAT column, row or field, for a business that charges none"],
      ["Picked first", "picker: the product's own list first, then the line's form with the item fixed and its facts; Back to the list"],
      ["Discount as money", "discountAmount: the discount is an amount, up to the line's own"],
      ["Own fields", "lineFields with the slots line-top, line-bottom and line-view; units; words"]
    ],
    "variants": "sale · VAT beside · no VAT · purchase · stock · stock with lots · read-only · picked first, discount as money",
    "used": "Documents with lines: offers, orders, invoices, receipts, transfers (a product's modules)"
  },
  {
    "name": "Entry rows",
    "ui": "EntryRows",
    "tag": "Forms",
    "specs": [
      ["For", "many new records in one save, when every field is typed for every record"],
      ["Not for", "the lines of a document: that is DocLines"],
      ["Row", "a box with its number, its fields in two columns (one on a phone) and Remove; the first field takes the focus when a row is added"],
      ["Limits", "min 1, max 100"],
      ["Errors", "per row, by its id"]
    ],
    "variants": "one row · several · with an error",
    "used": "Receiving goods, prices for several items"
  },
  {
    "name": "Document flow · trail",
    "ui": "DocFlow, DocTrail",
    "tag": "Data",
    "specs": [
      ["Flow", "the main road of a workflow as steps; the step it is on is marked; a side exit (canceled, expired) shows its pill"],
      ["Trail", "the documents before and after this one, in order, each a RecordLink; the current one is plain text"]
    ],
    "variants": "on the road · ended early · trail with the current document",
    "used": "The top of a document's Overview"
  },
  {
    "name": "Product loader",
    "ui": "ProductLoader",
    "tag": "Display",
    "specs": [
      ["Into and out of the app", "brand/loader-page.svg, square at 56px, in place of the ring and the mark tile"],
      ["First load", "brand/loader-boot.svg (else the page loader), up to 150px wide: the boot curtain and the phone splash"],
      ["Color", "currentColor (the curtain's text) and its opacities; cut-outs in var(--cut) (the curtain)"],
      ["Motion", "CSS inside the SVG; stopped under reduced motion; none set: the ring and the mark"]
    ],
    "variants": "page · boot · none set",
    "used": "Page curtain, boot curtain (web/index.html), phone splash"
  },
  {
    "name": "Button",
    "ui": "Button",
    "tag": "Actions",
    "specs": [
      [
        "Heights",
        "default 36 · sm 32 · lg 40 · icon 36×36 · icon-sm 32×32"
      ],
      [
        "Padding",
        "default 16px x · sm 12px x · lg 32px x"
      ],
      [
        "Font",
        "14px / 500 (sm: 12px)"
      ],
      [
        "Radius",
        "rounded-md"
      ],
      [
        "Icon gap",
        "8px"
      ]
    ],
    "variants": "default, secondary, outline, ghost, destructive, link",
    "used": "Everywhere. One primary (default) button per view."
  },
  {
    "name": "Field",
    "ui": "Field: label, control, help, error",
    "tag": "Forms",
    "specs": [
      [
        "Stack",
        "label above, the control, help under it, the error under that; gap-1.5"
      ],
      [
        "Required",
        "a CSS star on the label"
      ],
      [
        "Error",
        "text-xs destructive; the control is marked aria-invalid and described by the message (aria-describedby); no role=alert: a refused submit focuses the first field with an error, which reads its own"
      ]
    ],
    "variants": "plain · required · with help · with an error",
    "used": "Every form field"
  },
  {
    "name": "Input",
    "ui": "Input",
    "tag": "Forms",
    "specs": [
      [
        "Height",
        "36px (auth screens 40px)"
      ],
      [
        "Padding",
        "12px x, 4px y; 32px left with a leading icon"
      ],
      [
        "Font",
        "14px"
      ],
      [
        "Border",
        "1px input token, focus ring 1px ring token; aria-invalid: destructive border and ring"
      ],
      [
        "Radius",
        "rounded-md"
      ]
    ],
    "variants": "with leading icon, with trailing button, line-input (builder titles)",
    "used": "Settings, search, sign-in, builder."
  },
  {
    "name": "Number input",
    "ui": "NumberInput",
    "tag": "Forms",
    "specs": [
      [
        "For",
        "a quantity, a price or an amount a user types"
      ],
      [
        "Commas",
        "thousands are grouped while typing; one typed or pasted with commas is read right; the value has none"
      ],
      [
        "Decimals",
        "3 by default; 2 for money, 0 for whole numbers"
      ],
      [
        "Refused",
        "refuse(v) says why a finished number cannot be right (a scanned barcode); the one before stays and the words show under the field"
      ],
      [
        "Width",
        "full, or fit: as wide as its number, from 64px"
      ],
      [
        "Height",
        "36px; in a stepper (bare) 44px on a phone"
      ]
    ],
    "variants": "plain, fit, bare in a stepper",
    "used": "Document lines, lots, any quantity or price."
  },
  {
    "name": "Select",
    "ui": "Select",
    "tag": "Forms",
    "specs": [
      [
        "Trigger",
        "36px (sm 32px), 12px x padding, chevron 16px at 50% opacity"
      ],
      [
        "Content",
        "portal, min-width 12rem, max-height 18rem, 4px padding, collisionPadding 8"
      ],
      [
        "Item",
        "6px y · 8px left · 32px right (check)"
      ],
      [
        "Radius",
        "rounded-md"
      ]
    ],
    "variants": "default, sm, with icons, grouped",
    "used": "Question type, permissions, filters, roles."
  },
  {
    "name": "Checkbox · Switch · Radio",
    "ui": "Checkbox, Switch, RadioGroup",
    "tag": "Forms",
    "specs": [
      [
        "Checkbox",
        "16×16, rounded-sm, 1px primary border, check 12px stroke 3"
      ],
      [
        "Switch",
        "36×20 track, 16px thumb, moves 16px"
      ],
      [
        "Radio",
        "16×16 circle, 8px dot"
      ],
      [
        "Hit area",
        "wrap in a label row ≥ 36px tall (44px on respondent forms)"
      ]
    ],
    "variants": "checked, unchecked, indeterminate (tree parents), disabled",
    "used": "Permissions, settings, grant dialog, respondent answers."
  },
  {
    "name": "Badge · Status pill",
    "ui": "Badge",
    "tag": "Display",
    "specs": [
      [
        "Badge",
        "12px / 600, 8px x · 2px y, rounded-md"
      ],
      [
        "Pill",
        "11px / 500, 8px x · 2px y, rounded-full, 6px dot"
      ],
      [
        "Color",
        "state color at 15% fill, text in text token (never series color)"
      ]
    ],
    "variants": "default, secondary, outline, destructive, warning; Live/Draft/Closed/Archived pills",
    "used": "Form status, invite status, roles, violations."
  },
  {
    "name": "Tabs",
    "ui": "Tabs, TabsList, TabsTrigger",
    "tag": "Navigation",
    "specs": [
      [
        "Track",
        "36px, muted fill, 4px padding, rounded-lg"
      ],
      [
        "Trigger",
        "12px x, 4px y, 14px / 500, active = background + shadow"
      ],
      [
        "Count",
        "11px pill inside the trigger"
      ],
      [
        "Overflow",
        "wrapper scrolls sideways on phones"
      ]
    ],
    "variants": "inline, full width (phone header row)",
    "used": "Builder tabs, results sub-tabs, roles detail, status filters."
  },
  {
    "name": "Card · KPI tile",
    "ui": "Card (+ app pattern)",
    "tag": "Display",
    "specs": [
      [
        "Card",
        "rounded-xl, 1px border, card fill, shadow-sm; padding 16px (sm: 20px)"
      ],
      [
        "KPI tile",
        "14px padding, label 12px/500, value 24px/600 tabular, icon chip 24×24 rounded-md"
      ],
      [
        "Long value",
        "drawn smaller on one line in its tile (FitFigure), never cut, broken or rounded"
      ],
      [
        "Gap",
        "8px between tiles, 12px between cards"
      ],
      [
        "Motion",
        "rise-in 420ms, stagger 60ms, count-up 700ms"
      ]
    ],
    "variants": "plain, with top accent strip (4px), KPI with sparkline or meter",
    "used": "All dashboards and lists."
  },
  {
    "name": "DropdownMenu",
    "ui": "DropdownMenu, DropdownMenuContent, DropdownMenuItem",
    "tag": "Overlays",
    "specs": [
      [
        "Content",
        "portal, min-width 13rem, 4px padding, rounded-md, shadow-md, collisionPadding 8"
      ],
      [
        "Item",
        "8px x · 6px y, 14px, icon 16px at 70%"
      ],
      [
        "Label",
        "14px / 600"
      ],
      [
        "Motion",
        "120ms pop"
      ]
    ],
    "variants": "items, checked items, destructive item, separator, label",
    "used": "Row actions (⋮), theme, user menu, create menu."
  },
  {
    "name": "Dialog · Sheet",
    "ui": "Dialog, Sheet",
    "tag": "Overlays",
    "specs": [
      [
        "Dialog",
        "max-width 512px, 24px padding, 16px gap, rounded-xl (bottom sheet on phones), max-height 100dvh − 2rem, scrolls"
      ],
      [
        "Overlay",
        "black 70%"
      ],
      [
        "Sheet",
        "right: full width → 512px; left (nav): 300px; 220ms slide"
      ],
      [
        "Footer",
        "buttons right-aligned; stacked reversed on phones"
      ]
    ],
    "variants": "confirm, form, destructive confirm; sheet right/left",
    "used": "Publish, grant access, gear popup, response detail, the menu on narrow screens."
  },
  {
    "name": "Tooltip · Toast",
    "ui": "Tooltip, Sonner",
    "tag": "Feedback",
    "specs": [
      [
        "Tooltip",
        "primary fill, 12px text, 12px x · 6px y, 300ms delay, portal"
      ],
      [
        "Toast",
        "max-width 384px, 14px padding, title 14px/500, description 12px, icon 16px, 3.4s"
      ],
      [
        "Position",
        "toasts bottom-center on phones, bottom-right from lg"
      ]
    ],
    "variants": "default, danger (timer)",
    "used": "Icon buttons, confirmations after every action."
  },
  {
    "name": "Table · Card list",
    "ui": "Table (+ responsive pattern)",
    "tag": "Data",
    "specs": [
      [
        "Header",
        "12px / 500 muted, 16px x · 10px y, bottom border"
      ],
      [
        "Row",
        "16px x · 10px y, hover accent/50, whole row clickable"
      ],
      [
        "Numbers",
        "right-aligned, tabular figures"
      ],
      [
        "< 640px",
        "becomes a card list"
      ]
    ],
    "variants": "table, card list, empty state",
    "used": "Forms list, responses, users, menu management."
  },
  {
    "name": "Sidebar item",
    "ui": "Sidebar, SidebarMenuButton, SidebarMenuSub",
    "tag": "Navigation",
    "specs": [
      [
        "Width",
        "240px expanded, 64px rail"
      ],
      [
        "Item",
        "36px tall, 10px x, 10px icon gap, icon 16px; sub-item 32px"
      ],
      [
        "Active",
        "accent fill + 500 weight"
      ],
      [
        "Group label",
        "11px / 600 uppercase, 16px above"
      ]
    ],
    "variants": "link, dropdown (accordion), panel (push), section, rail + flyout",
    "used": "Main navigation, configured in Menu Management."
  },
  {
    "name": "Pin input (OTP)",
    "ui": "PinInput",
    "tag": "Forms",
    "specs": [
      [
        "Box",
        "48×48 (44 wide on phones), 18px / 600 tabular, rounded-md"
      ],
      [
        "Focus",
        "accent border + 2px ring at 30%"
      ],
      [
        "Behavior",
        "auto-advance, backspace goes back, paste fills all, submit on 6th digit"
      ]
    ],
    "variants": "respondent email code (form accent), admin 2FA (primary)",
    "used": "Respondent verification, two-step sign-in."
  },
  {
    "name": "Empty · Skeleton · No access",
    "ui": "Skeleton (+ patterns)",
    "tag": "Feedback",
    "specs": [
      [
        "Empty",
        "dashed border, 40–56px y padding, 48px icon circle, title 18px/600, one primary action"
      ],
      [
        "Skeleton",
        "muted/70 fill, pulse, same radius as the real element"
      ],
      [
        "No access",
        "lock circle, names the missing permission, Request access"
      ]
    ],
    "variants": "empty list, filtered empty, loading, 403",
    "used": "New organization, search with no results, org switching, hidden pages."
  },
  {
    "name": "List toolbar · Filters",
    "ui": "ListToolbar, FiltersDialog, RefreshButton (app pattern)",
    "tag": "Data",
    "specs": [
      [
        "Order",
        "Refresh · Filters (n) · Clear n · Sort … toggle · New"
      ],
      [
        "Bar",
        "card, 6px padding, rounded-xl; buttons ghost sm"
      ],
      [
        "Filters",
        "Simple = natural operator; Advanced = operator per field; one request on Apply"
      ],
      [
        "Chips",
        "one chip per active filter + the search, each removable"
      ],
      [
        "Phone",
        "icons with counts; dialog becomes a bottom sheet"
      ]
    ],
    "variants": "with quick-filter tabs above · with layout toggle",
    "used": "Forms, Users, Locations, Media"
  },
  {
    "name": "File picker · Media library",
    "ui": "FilePicker, MediaLibraryDialog (app pattern)",
    "tag": "Forms",
    "specs": [
      [
        "Sources",
        "Upload (drop, browse, paste, camera on phones) or Media library"
      ],
      [
        "Local",
        "local: the file stays in the page (v-model is the File), no Media library: an import, a file the form sends itself"
      ],
      [
        "Endings",
        "extensions: only those endings (.csv), listed in the limits line, others refused when dropped or pasted, no camera"
      ],
      [
        "Limits",
        "types, max size and max files shown before choosing"
      ],
      [
        "Row",
        "thumb 40px, name, type · size, progress bar 6px, Cancel / Retry + reason"
      ],
      [
        "Value",
        "media ids; uploads land in Media at once"
      ],
      [
        "Library",
        "searchable grid, type chips, single or multi select"
      ]
    ],
    "variants": "single · multiple · image only · PDF only · local · file endings",
    "used": "Location photo, organization logo, Media page, imports"
  },
  {
    "name": "API select",
    "ui": "ApiSelect (Combobox + server search)",
    "tag": "Forms",
    "specs": [
      [
        "Paging",
        "page numbers for small tables, cursor (after=) for big or busy ones; 20 per page; has_more, no totals"
      ],
      [
        "Load more",
        "invisible marker 120px before the end triggers the next page; \"Loading more…\" row; Retry on failure"
      ],
      [
        "Search",
        "from 2 letters, 300ms after typing stops; new search cancels the old request; exact → starts with → contains"
      ],
      [
        "Selected label",
        "a) record sends { id, label, sub } · b) one batched ids[] lookup per module per tick · c) shared label store"
      ],
      [
        "Pinned",
        "current choices first under \"Selected\", left out of later pages"
      ],
      [
        "Stale",
        "archived = grayed + (archived); restricted = lock + \"Restricted record\"; deleted = \"Deleted record\"; warning under the field; never cleared silently"
      ],
      [
        "Cache",
        "same module + filters + search reopens instantly, refreshes in the background (60s)"
      ],
      [
        "Phone",
        "bottom sheet with Done"
      ],
      [
        "As a dialog",
        "the default (a product may choose the list instead): the middle of the screen (the bottom on phones) with Clear and Save; several choices are one change, made by Save; the footer counts them and Show selected lists them alone, so it never grows; closing it any other way changes nothing"
      ],
      [
        "Long names",
        "a single pick wraps its chosen value and its options' labels and sub lines; the button grows; a multiple pick's chips are unchanged, and the names behind +N wrap in its tooltip"
      ]
    ],
    "variants": "single · multiple · cursor · as a list · with labels from the record · stale values",
    "used": "Location parent and ward, invite locations, delegations, new request"
  },
  {
    "name": "Rich text",
    "ui": "RichText (Tiptap in the build)",
    "tag": "Forms",
    "specs": [
      [
        "Toolbar",
        "B I U · H2 H3 quote · lists · link · clear; 32px buttons, sticky, scrolls on phones"
      ],
      [
        "Shortcuts",
        "\"- \" list, \"1. \" numbered, \"> \" quote, \"## \" heading, Ctrl+K link"
      ],
      [
        "Paste",
        "cleaned to the allowlist"
      ],
      [
        "Output",
        "HTML, sanitized again on the server"
      ],
      [
        "Limit",
        "counter turns red past the limit"
      ]
    ],
    "variants": "with limit · without",
    "used": "Location directions, invitation footer"
  },
  {
    "name": "Date picker",
    "ui": "DatePicker (Popover + Calendar)",
    "tag": "Forms",
    "specs": [
      [
        "Trigger",
        "looks like an input with a calendar icon and clear X"
      ],
      [
        "Header",
        "inside the card: ‹ · Month ▾ · Year ▾ · ›; switchers swap the day grid for a 3×4 month or year grid in the same width"
      ],
      [
        "Calendar",
        "Monday first, today bold, selected filled, 32px cells"
      ],
      [
        "Keys",
        "arrows move a day/week, PageUp/PageDown a month, Enter picks, Esc backs out"
      ],
      [
        "Surface",
        "popover 288px on desktop; bottom-sheet modal on phones"
      ],
      [
        "Footer",
        "Today · Clear"
      ]
    ],
    "variants": "single · range (two pickers) · min/max",
    "used": "Filters, schedules"
  },
  {
    "name": "Drafts",
    "ui": "DraftBanner, DraftStatus, My drafts (useFormDraft)",
    "tag": "Feedback",
    "specs": [
      [
        "Autosave",
        "4s after the last change, to the server"
      ],
      [
        "Footer",
        "Saving… / Draft saved 12:41 / Unsaved changes + Save draft"
      ],
      [
        "Create",
        "\"You have 2 drafts\" → picker: Resume, Delete"
      ],
      [
        "Edit",
        "warning banner: unsaved changes from 2 hours ago · Discard · Restore"
      ],
      [
        "Never",
        "secrets, one-shot dialogs, wizards"
      ]
    ],
    "variants": "create · edit",
    "used": "New location, location details; every create/edit form"
  },
  {
    "name": "Core module page",
    "ui": "Details header, DetailsTabs, Overview cards, RecordLink, DeleteDialog",
    "tag": "Navigation",
    "specs": [
      [
        "Header",
        "breadcrumb · icon tile 44px · title 24px · code + type + status"
      ],
      [
        "Buttons",
        "Refresh · Edit · primary action · More (⋮); delete lives in More"
      ],
      [
        "Tabs",
        "Overview first, History last; state in ?tab="
      ],
      [
        "Overview",
        "icon + label + value grids in cards; Timeline card with created/updated and by whom"
      ],
      [
        "Related",
        "link opens the target panel in a sheet with View full page"
      ],
      [
        "Delete",
        "dependency check, then type YES"
      ]
    ],
    "variants": "full page · embedded preview",
    "used": "Locations (reference), every core module"
  },
  {
    "name": "Top-bar search",
    "ui": "HeaderSearch (Combobox + portal)",
    "tag": "Navigation",
    "specs": [
      [
        "Box",
        "max 384px, 36px, scope chip on the right (Forms, Users…)"
      ],
      [
        "List mode",
        "filters the list in place; strip shows the match count + Search everywhere"
      ],
      [
        "Parent mode",
        "details pages: top matches of the parent module"
      ],
      [
        "Global",
        "Dashboard: groups of 5 with See all"
      ],
      [
        "Phone",
        "icon → full-width bar; global results full screen"
      ],
      [
        "Keys",
        "↑ ↓ Enter Esc, Ctrl/⌘K"
      ]
    ],
    "variants": "list · parent · global · phone",
    "used": "Top bar on every searchable page"
  },
  {
    "name": "Organization switcher",
    "ui": "OrgSwitcher (Popover)",
    "tag": "Navigation",
    "specs": [
      [
        "Trigger",
        "avatar 32px, name 14/600, role · address 12px"
      ],
      [
        "Popover",
        "288px, portalled, opens right of the rail when collapsed"
      ],
      [
        "Row",
        "avatar, name, role · form count, check or ⌥n shortcut"
      ],
      [
        "Footer",
        "Create organization"
      ]
    ],
    "variants": "expanded · rail",
    "used": "Sidebar top"
  },
  {
    "name": "View as banner",
    "ui": "ViewAsBanner, ViewAsDialog",
    "tag": "Feedback",
    "specs": [
      [
        "Banner",
        "warning tint, 36px, eye icon, who · role · location · read-only, Exit"
      ],
      [
        "Header",
        "Exit view button stays visible while scrolling"
      ],
      [
        "Dialog",
        "user list with role and primary location, start location select, audit note"
      ]
    ],
    "variants": "—",
    "used": "Everywhere while viewing as"
  },
  {
    "name": "Approval steps",
    "ui": "ApprovalSteps, ApproveDialog",
    "tag": "Data",
    "specs": [
      [
        "Step",
        "32px state circle (done teal, waiting amber, rejected red), name 14/500, rule 12px muted"
      ],
      [
        "Approvers",
        "chips with initials + why (role at which location)"
      ],
      [
        "Escalation",
        "amber chip when nobody holds the role at the location chain"
      ],
      [
        "Decision",
        "tinted card: who, decision, delegated-by note, quoted comment"
      ],
      [
        "Compact",
        "row dots, 20×6px each"
      ]
    ],
    "variants": "full timeline · compact dots",
    "used": "Approvals inbox and request page"
  }
]

/**
 * Library entries the prototype's inventory has no card for. Their contracts are in
 * components_api.json; the cards keep every library component demoed on this page.
 */
DS_COMPONENTS.push(
  {
    name: 'SaveBar · LeaveGuard',
    ui: 'app SaveBar + useLeaveGuard',
    tag: 'Feedback',
    specs: [['Bar', 'sticky bottom-3, rounded-xl, bg-popover, shadow-lg, p-2.5'], ['Counts', '+added (c1) · −removed (destructive), tabular figures'], ['Actions', 'Discard (outline) left, Save (primary) right'], ['Guard', 'Stay · Discard and leave · Save and leave'], ['Motion', 'Fades in (150ms) when changes appear']],
    variants: 'counts only, with "affects N users" line',
    used: 'Staged edits that save as one change (role permissions and menus).',
  },
  {
    name: 'ApprovalGate · NotificationChannels',
    ui: 'app ApprovalGate + NotificationChannels + useApprovalGate',
    tag: 'Data',
    specs: [['Gate dialog', 'AppDialog md: subject, route preview, note, Send request'], ['Channel chips', 'h-8 rounded-full (sm h-7)'], ['Selected chip', 'border-primary, bg-primary/10'], ['In-app', 'Always on, cannot be turned off'], ['Required', 'Switch: sends even to users who opted out']],
    variants: 'gate dialog, channel picker (default, sm), with required switch',
    used: 'Actions behind an approval workflow and workflow notification settings.',
  },
)

DS_COMPONENTS.push(
  {
    name: 'Page curtain',
    ui: 'app PageCurtain + useCurtain',
    tag: 'Feedback',
    specs: [['Halves', 'two halves slide in from the sides, 440ms close, 600ms open, cubic-bezier(.7,0,.3,1)'], ['Color', '--curtain (bright teal, dark text; deep green, light text in dark mode)'], ['Loader', 'spinner ring + logo + "Opening {page}…", shown only if the next page takes over 300ms'], ['Plays', 'first load (closed in index.html), sign-in and out, another organization, View as'], ['Between pages', 'no curtain: the menu stays, the page rises in (10px, 220ms), and a half transparent veil shows a wait over 120ms (PageVeil)'], ['Never', 'between sign-in steps, between tabs, or with reduced motion']],
    variants: 'first load ("Loading Bootbox…"), into the app ("Opening Dashboard…")',
    used: 'Router: wherever the whole screen changes.',
  },
  {
    name: 'Modal host',
    ui: 'app ModalHost + useModal',
    tag: 'Feedback',
    specs: [['Host', 'mounted once in App.vue; renders the stack of open dialogs and sheets'], ['API', 'openModal(Component, props?, { onClose }) → { id, close, result }'], ['Stack', 'later modals sit above earlier ones; Escape closes only the top-most'], ['Ownership', 'the host owns `open` and passes onUpdate:open; components keep their v-model:open prop']],
    variants: 'one dialog, stacked dialogs',
    used: 'Every dialog and sheet in the app (FRONTEND_RULES: never a local ref(false)).',
  },
)

/* Foundation components (list, tree, matrix, access). Same rule: not in the prototype's inventory, so they get cards here. */
DS_COMPONENTS.push(
  {
    name: 'List footer',
    ui: 'app ListFooter',
    tag: 'Data',
    specs: [['Range', '"1–10 of 84", text-xs, tabular figures'], ['Per page', 'Select sm: 10 / 25 / 50 / 100, label hidden on phones'], ['Pager', 'Previous / Next outline buttons (icon only on phones) with "Page n of m"'], ['Frame', 'card: rounded-xl border bg-card; inline: border-t only'], ['State', 'page and per_page live in the URL via useListQuery']],
    variants: 'card, inline, first page, last page',
    used: 'Under server lists (Media, Queue, Scheduled tasks, Activity, Logs) and inside ListCard.',
  },
  {
    name: 'Card grid',
    ui: 'app CardGrid',
    tag: 'Data',
    specs: [['Grid', 'gap-3; 2, 3, 4 or 5 columns across sm and lg'], ['Card', 'rounded-xl border bg-card p-2 shadow-sm, hover:shadow-md'], ['Open', 'stretched link covers the card'], ['Actions', 'top right, z-10 above the link'], ['Loading', 'pulsing placeholder cards; refetch dims the grid']],
    variants: '2 to 5 columns, with actions, loading, empty',
    used: 'Media library grid.',
  },
  {
    name: 'Permission matrix',
    ui: 'app PermissionMatrix',
    tag: 'Forms',
    specs: [['Header', 'All / Applied / Not applied radiogroup (bg-muted track), search input h-8, "n applied · n not"'], ['Module', 'rounded-lg border; bg-muted/30 header with tri-state checkbox, count, chevron'], ['Row', 'checkbox, label, mono Module.action, "Shows <menu>" chip (sm+), Applied (text-c1) / Not applied'], ['Read-only', 'checkboxes disabled and a lock notice with the reason']],
    variants: 'editable, read-only, filtered',
    used: 'Role Permissions tab.',
  },
  {
    name: 'Menu visibility tree',
    ui: 'app MenuVisibilityTree',
    tag: 'Forms',
    specs: [['Parent row', 'tri-state checkbox, icon, name, Visible (bg-c1/15) / Hidden (bg-muted) pill'], ['Child row', 'pl-10 with a 1px connector, checkbox, icon, name, mono permission, eye icon'], ['Rule', 'a parent is Visible when any child is (OR rule)']],
    variants: 'editable, read-only',
    used: 'Role Menus tab.',
  },
  {
    name: 'Sortable tree',
    ui: 'app SortableTree',
    tag: 'Data',
    specs: [['Rows', 'divide-y list; children pl-9 with a connector; group headings 11px uppercase'], ['Grip', 'GripVertical button 24x28px, the only drag handle'], ['Pointer', 'native HTML5 drag; rows reorder live while dragging, then reorder is emitted once'], ['Keyboard', 'Enter picks up, Up/Down move, Enter drops, Escape cancels, announced in a live region']],
    variants: 'parents and children, groups, disabled',
    used: 'Menu Management.',
  },
  {
    name: 'Avatar · AvatarStack',
    ui: 'app Avatar + AvatarStack',
    tag: 'Display',
    specs: [['Sizes', 'xs 24 / sm 28 / md 32 / lg 40, rounded-full, uppercase initials, font-semibold'], ['Tones', 'primary (bg-primary/10), muted, auto (chart tint per name)'], ['Stack', '-ml-1.5 overlap with ring-2 ring-card, then "+n" in muted text']],
    variants: 'sizes, tones, stack with overflow, empty stack',
    used: 'User columns, holders, users.',
  },
  {
    name: 'Grant dialog',
    ui: 'app GrantDialog',
    tag: 'Overlays',
    specs: [['Header', '"Give access to {menu}" and who is missing what; a parent menu appears as soon as any child is allowed'], ['Permissions', 'ticked rows: label, mono Module.action, "Already in: roles"'], ['Where', 'radio cards: Add to the role (primary, Recommended badge, users count) or Give only this user (warning tone, Reason field)'], ['Footer', 'Close (left), Grant n permissions']],
    variants: 'role subject, user subject, locked Owner role',
    used: 'Menu Management (Grant access); reusable from Users and Roles.',
  },
  {
    name: 'Access gate',
    ui: 'app AccessGate + useMenuAccess',
    tag: 'Feedback',
    specs: [['Decision', 'unknown segment: not found; leaf without its permission: No access with Request access; otherwise the slot'], ['Segment', 'defaults to the first path segment under /:org']],
    variants: 'allowed, denied, unknown',
    used: 'Every page under /:org, including the Coming soon pages.',
  },
)

/** Library entries; contracts are in components_api.json. */
DS_COMPONENTS.push(
  {
    name: 'Accent swatches',
    ui: 'app AccentSwatches',
    tag: 'Forms',
    specs: [['Swatch', '36px circle in its own accent, ring-2 ring-foreground and a check when selected'], ['Group', 'reka radio group, flex-wrap gap-3; arrow keys move between swatches']],
    variants: 'six accents, selected',
    used: "A form's accent (the organization's accent uses the Accent picker).",
  },
  {
    name: 'Accent picker',
    ui: 'app AccentPicker',
    tag: 'Forms',
    specs: [
      ['Swatches', 'six presets + Custom, 36px round, radiogroup; selected = 2px foreground ring + check'],
      ['Custom', 'hex field (mono, #RRGGBB) with live chip + 12 suggested colors; no native color picker'],
      ['Derived', 'dark shade, button text and curtain pair come from the one color'],
      ['Adjusted', 'warning-tint note with before → after chips when the light color had to darken'],
      ['Preview', 'light and dark panels: button, link, focus ring, curtain, the six contrast ratios with their minimums'],
    ],
    variants: 'full (Settings) · compact (create organization)',
    used: 'Settings › Brand color, Create organization.',
  },
  {
    name: 'Copy field',
    ui: 'app CopyField',
    tag: 'Forms',
    specs: [['Value', 'h-9 rounded-md border bg-muted/50 px-3, mono 12px, truncated'], ['Button', 'outline, Copy icon; the word hides below 640px'], ['Result', 'toast "Link copied", or "Copy this link" when the clipboard is refused']],
    variants: 'default',
    used: 'Queue run and log details: ids and values to copy.',
  },
)

/** System menus: payload / trace blocks and the live log tail. */
DS_COMPONENTS.push(
  {
    name: 'Code block',
    ui: 'app CodeBlock',
    tag: 'Data',
    specs: [['Frame', 'rounded-md border bg-muted/40, font-mono text-xs; header row (min-h-10) with the label, a wrap toggle and a Copy button'], ['Content', '<pre tabindex=0>, max-height 320px scrolls inside (and sideways when not wrapped); objects pretty-printed with 2 spaces'], ['Trace', 'one frame per line, muted line numbers, vendor/ frames muted'], ['Phones', 'header buttons are icon-only; the page never scrolls sideways'], ['Empty', '12px muted line']],
    variants: 'json object, stack trace, long line (scroll / wrap), empty',
    used: 'Queue run details (payload, error, trace), log details, scheduled run output, activity diffs.',
  },
  {
    name: 'Log tail',
    ui: 'app LogTail',
    tag: 'Data',
    specs: [['Frame', 'rounded-md border bg-muted/40; header with a status dot + word, Pause / Resume (Reconnect when ended or lost), Follow toggle and Clear'], ['Lines', 'font-mono text-xs, whitespace-pre-wrap break-all; .ERROR lines tinted destructive, .WARNING tinted warning'], ['Follow', 'sticks to the newest line; scrolling up turns it off and a "Jump to latest" pill shows when lines arrive'], ['Empty', '"Waiting for log lines…"']],
    variants: 'live, paused, ended, connection lost, empty',
    used: 'Logs: Live tab (useLogStream over SSE).',
  },
)

/** Bootbox library entries: scoped lists, priority columns and the organization accent; contracts in components_api.json. */
DS_COMPONENTS.push(
  {
    name: 'List rows',
    ui: 'app ListRows inside ListCard',
    tag: 'Data',
    specs: [['Views', 'full table: every column, scrolls inside the card with the header, the name and the actions in sight; fit table: the columns that fit, the rest behind +N more; cards: one per record, side by side from 300px'], ['Start', 'cards under 640px, else the fit table; the user\'s choice is remembered per list, for phones apart'], ['Header', '12px / 500 muted, 36px, sticky; sortable headers clickable'], ['Row', 'comfortable: 61px with the line under the name, 56px without; compact: 28px, one line; on a phone the line under the name is a column; the whole row is clickable'], ['Numbers', 'hero right-aligned, 600, tabular; never broken over two lines'], ['+N more', 'opens under the row, a label and a value each; many rows can be open'], ['Card', 'name and badges with the status at the right, two labeled lines, then Show N more; with a hero, status left and hero right on a line of their own'], ['Columns', 'tick to show, drag or arrows to order, the name first and locked, Reset; row height'], ['Nothing cut', 'no truncate, ellipsis or line clamp; a column goes behind +N more before its text would break; only a text over 420px wraps']],
    variants: 'full, fit, cards, comfortable, compact, a row open, batch, empty',
    used: 'Every list that shows rows: Users, Roles, Locations, Location › Users, product modules. Not Logs or Queue (report tables).',
  },
  {
    name: 'List card',
    ui: 'app ListCard + ListRows, ListShare, useListQuery({ scope }), useQuickFilter',
    tag: 'Data',
    specs: [['Rows', 'toolbar (filters, clear, sort, refresh | View, More, actions; one line) · quick tabs (own scrollable row, only when declared) · search (own row) · chips · summary · header · rows · footer, in that order at every width'], ['Card', 'one card for controls and rows; rounded-xl, border, shadow-sm'], ['View', 'one dialog: the view, the columns and their order, the row height; see List rows'], ['More', 'by name: Select many rows, Import from a file, Export, Copy link to this view; only what the list has and the user may do'], ['Search', 'own search box (?q=) when scoped or on page-level tabs; otherwise the top bar shows as a chip'], ['Scoped', 'parent filter, column and search removed; no Refresh (page header has it); create opens the form with the parent locked'], ['Footer', 'rows shown, per page and pages when there is more than one page']],
    variants: 'list page · scoped details tab · page-level tab · with summary strip',
    used: 'Users, Roles, Locations, Location › Users; every Bootbox list',
  },
  {
    name: 'Locked field',
    ui: 'app LockedField',
    tag: 'Forms',
    specs: [['Use', 'a parent value set by the page you came from (create from a scoped tab)'], ['Look', 'muted box, value + optional sub line, lock icon; not focusable, not editable'], ['Label', 'same label as the field it replaces']],
    variants: 'with sub line · without',
    used: 'Create from a details tab (Bootbox: New location under a location, New task for a user, New note on a task)',
  },
  {
    name: 'Organization accent',
    ui: 'applyAccent(key), ACCENTS',
    tag: 'Display',
    specs: [['Recolors', '--primary, --ring, --primary-foreground (where needed) and the curtain pair, light and dark; nothing else'], ['Default', 'blue; an unknown key falls back to blue'], ['Curtain', 'light = bright tint with dark text, dark = deep shade with light text, at least 6:1'], ['When', 'entering an organization (org store setCurrent), when its accent changes; the boot curtain uses the last accent this browser saw']],
    variants: 'teal · blue · violet · rose · amber · slate',
    used: 'The whole app per organization; picked on Settings › Branding.',
  },
)

/** Bootbox library entries documented in components_api.json, given cards and demos here. */
DS_COMPONENTS.push(
  {
    name: 'Icon',
    ui: 'ui Icon (Lucide by name)',
    tag: 'Display',
    specs: [['Size', '16px default; 13–15px inside small buttons and chips'], ['Stroke', '2 (currentColor)']],
    variants: 'any Lucide icon name',
    used: 'Everywhere: buttons, menus, tiles, states.',
  },
  {
    name: 'Label · Textarea',
    ui: 'ui Label, Textarea',
    tag: 'Forms',
    specs: [['Label', '14px / 500; a required mark when required'], ['Textarea', 'rows 3 by default; with max, a counter under the field that turns red past the limit']],
    variants: 'label, required label, textarea with and without max',
    used: 'Invite user, New role and Edit role dialogs.',
  },
  {
    name: 'App shell',
    ui: 'app AppShell',
    tag: 'Navigation',
    specs: [['Sidebar', 'persistent on lg+ (240px, 64px rail); a left sheet below lg'], ['Top bar', 'sticky: hamburger with "Menu" under it, page title, contextual search, header buttons, account menu'], ['Main', 'on the canvas ground']],
    variants: 'expanded, rail, phone sheet, with view-as banner',
    used: 'OrgLayout: every page under /:org.',
  },
  {
    name: 'Overview sections',
    ui: 'app FactSections',
    tag: 'Display',
    specs: [['Row', 'a faint label and a bright value on one line, a hairline under every row'], ['By the card\'s width', 'wide: two columns; medium: one; narrow: the label on top'], ['Short values', 'never wrap: cut with … and whole on hover'], ['Links', 'a column of their own beside the rest on a wide page']],
    variants: 'wide, narrow; with links aside; long text',
    used: 'Every generated details page\'s Overview.',
  },
  {
    name: 'Media thumb',
    ui: 'app MediaThumb',
    tag: 'Display',
    specs: [['Image', 'fetched as a blob with the bearer token'], ['Other files', 'type icon']],
    variants: 'sm, md; image, file',
    used: 'Media page, media preview, location details, FilePicker.',
  },
  {
    name: 'Notification settings sheet',
    ui: 'app NotificationSettingsSheet',
    tag: 'Overlays',
    specs: [['Channels', 'In-app always on (locked); Email, SMS and Push can be switched off'], ['Needs', 'SMS needs a phone number, Push needs the app on a device']],
    variants: 'with and without phone and push',
    used: 'Account menu: Notification settings.',
  },
  {
    name: "Meter",
    ui: "Meter",
    tag: "Display",
    specs: [
      ["Fill", "every percentage bar: 0 → value on first view (600ms), old → new on a change; never on a re-render"],
      ["Track", "the bar's own element (rounded-full, a muted or tinted track); the Meter is the fill inside it, colored by its class"],
      ["Axis", "x by default; axis=\"y\" grows a column from its baseline"],
      ["Stagger", "delay in 40ms steps, at most 12"],
      ["Live", "instant for a live meter (a countdown): starts at its value"],
      ["Reduced motion", "the value at once"],
    ],
    variants: "bar · column · live",
    used: "KPI completion, location and role bars, job and upload progress, report bars",
  },
  {
    name: "Motion pieces",
    ui: "Num, Collapse, TabPanel",
    tag: "Display",
    specs: [
      ["Num", "a number that tweens to its new value (400ms, tabular figures); count: from 0 on first view (700ms)"],
      ["Collapse", "one v-if child: height + fade in 180ms, out 135ms"],
      ["TabPanel", "a tab's content: 120ms fade when the tab changes, not on first render"],
      ["Helpers", "useListMotion (ListRows), useDrawIn, motionInvalid, motionShake, motionMs, chartMotion"],
      ["Tokens", "--dur-fast 120 · --dur-base 180 · --dur-slow 280 · --ease-standard · --ease-exit"],
      ["Reduced motion", "all off: values at once, nothing shakes, staggers or tweens"],
    ],
    variants: "see the Motion tab",
    used: "KPI tiles, counts, totals, collapsibles, details tabs",
  },
  {
    name: "Charts",
    ui: "Chart card (app pattern, SVG/HTML)",
    tag: "Data",
    specs: [
      ["Bars", "≤ 20px thick, 4px rounded end, square at baseline, 700ms grow, 40ms stagger"],
      ["Palette", "c1 teal, c2 amber, c3 blue, c4 rose, c5 violet; max 5 then gray \"Other\" (validated)"],
      ["Text", "labels and values in text tokens, never series color"],
      ["Hover", "tooltip on every mark; table view always available"],
    ],
    variants: "bars, donut, columns, 100% stacked, heatmap, rating summary, table",
    used: "Results summary, sparklines in KPI tiles and form cards.",
  },
  {
    name: "Batch mode",
    ui: "useBatch, BatchBar, ListRows",
    tag: "Data",
    specs: [
      ["Off", "no tick boxes; Select many rows in the More menu (or a long press on a phone) turns it on"],
      ["Bar", "Done · count · Tick this page · All N that match · Clear · actions (2 + More; phone: bottom bar)"],
      ["Run", "≤100 at once with done/skipped and why; all that match or more = a job; deletes need YES"],
      ["Clears", "filters or search change clears the ticks (toast); Esc or Done ends"],
    ],
    variants: "off · ticked rows · all that match · result",
    used: "Users, Trash",
  },
  {
    name: "AppDialog · Record dialog",
    ui: "openDialog, DialogStack, RecordTabView",
    tag: "Overlays",
    specs: [
      ["Sizes", "sm 420 · md 560 · lg 760 · xl 1100 · full; from what it holds, never from depth"],
      ["Header", "module · title · ⤢ Full screen (remembered) · the record's tabs; a trail of the dialogs below"],
      ["Footer", "Close · Open full page (left) · status · actions (right, main furthest right, More)"],
      ["Closing", "only the footer, Esc or Back, top dialog first; no ×; outside clicks do nothing"],
      ["Forms", "openForm(module, { prefill, lock, hide, disable, title, after }); useDialogFooter; a changed form keeps its draft when it closes"],
      ["Link", "?open=locations/ARU-01/users keeps the stack; ?form=locations.create&lock[parent]=… keeps a form"],
    ],
    variants: "record · confirm · form · info",
    used: "Requests (Its users), Locations (parent)",
  },
  {
    name: "Help · How do I…",
    ui: "HelpPage, HelpArticlePage, HowDoI",
    tag: "Help",
    specs: [
      ["Articles", "Markdown in docs/help/articles/<lang>/, one per task, grouped by module"],
      ["Pictures", "tools/help/build.js draws ①②③ on the named elements; desktop light + phone dark; legend under each"],
      ["In the app", "Help and guides (sidebar foot) · How do I… (top bar, every screen) · #/help/<id>"],
      ["Checks", "a missing marker fails the build; a screen change carries its articles (check.sh)"],
    ],
    variants: "list · search · article · sheet",
    used: "Help",
  },
  {
    name: "Report table · Chart builder",
    ui: "ReportTable, ColumnChooser, ChartBuilder (Highcharts), SavedViews",
    tag: "Data",
    specs: [
      ["Page", "a list page: Refresh · Filters · Sort · Group · Columns … Export; quick tabs, search, chips"],
      ["Table", "scrolls both ways in its card; header, pinned columns and totals row stay put"],
      ["Totals", "row under the table for the rows shown · strip at the top for every filtered row (server)"],
      ["Group, Columns", "dialogs like Filters: group by one field (start folded); show, order, pin, total per number column"],
      ["Chart", "Highcharts: column, bar, line, area, pie, scatter, number; X, measures, series, top N"],
      ["Exports", "table: Excel, CSV, PDF as a job · chart: PNG, SVG, PDF, data in the browser"],
    ],
    variants: "paged · all rows · grouped · strip on",
    used: "Reports",
  },
  {
    name: "Job progress · Job page",
    ui: "JobProgress, JobPage, My exports and reports",
    tag: "Feedback",
    specs: [
      ["Start", "the button starts a job; toast \"Export started · We'll let you know\""],
      ["Progress", "8px bar with the percent; \"You can leave this page\""],
      ["Done", "file card (name, rows, size, days kept) + Download + the first rows"],
      ["Failed", "plain-words summary, then one line per problem (Row 7 · …)"],
      ["Actions", "Run again on done, failed, expired; Cancel while running"],
    ],
    variants: "waiting · running · done · failed · expired · canceled",
    used: "My exports and reports, every export, report run and import",
  },
  {
    name: "Record link",
    ui: "RecordLink: a related record as a link, from the module registry",
    tag: "Navigation",
    specs: [
      ["Look", "primary text, PanelTop 13px (\"Open …\"; PanelRightOpen \"Preview …\" for the sheet), underline on hover"],
      ["Flow", "an inline link, its icon inline and kept with the first word: a long name wraps word by word inside a sentence; a 32px tap area from padding with a matching negative margin"],
      ["Click", "plain: the record's details page in a record dialog, on Overview or the link's tab; a module with no page: its preview in the side sheet with View full page · modifier or middle: new tab"],
      ["Address", "a real href #/{path}/{id}; View full page keeps ?tab= and stamps ?back="],
      ["No permission", "plain text + lock, the reason in the tooltip"],
      ["Empty / deleted / missing", "– · label struck through + Deleted · No longer exists"],
    ],
    variants: "link (dialog) · link (sheet, no page) · no permission · deleted · missing · empty",
    used: "Location parent, approval request location; every foreign key on every page",
  },
  {
    name: 'Extra tabs · a module\'s tab on another page',
    ui: 'defineModule({ extraTabs }), useExtraTabs, CoreModulePage record-module',
    tag: 'Navigation',
    specs: [
      ['Where', 'after the page\'s own tabs, before History (Overview first, History last)'],
      ['Who', 'hidden without its permission; ?tab= and a record dialog open it like the page\'s own tabs'],
      ['Content', 'the declaring module\'s component, given record-id (the uuid) and record (what the page loaded)'],
      ['Typing', "'<Module>.<tab>' in RecordExtraTabMap: a wrong page or tab fails the type check, also in openRecord"],
    ],
    variants: 'on the page, in a record dialog, hidden without permission',
    used: 'A product\'s module adding its own view of a core record, e.g. a location\'s tasks.',
  },
  {
    name: 'Organization avatar · New organization',
    ui: 'app OrgAvatar, NewOrgDialog',
    tag: 'Navigation',
    specs: [['Avatar', 'the organization\'s initial on its accent'], ['Dialog', 'Name, Address (the web address + slug from the name until edited), brand color; the address is checked as they type']],
    variants: 'avatar sm, md, lg; dialog checking, taken, error',
    used: 'Organization picker, dashboard, switcher; Create organization.',
  },
)

/** The six accents (one table): form accents, the organization's primary and its curtain pair. */
export { ACCENTS } from '@/components/app/accent-swatches/accents'

/** Library entry (DS_COMPONENTS name) → its demo file, ./demos/<file>Demo.vue. */
export const DEMO_FILES: Record<string, string> = {
  'Document lines': 'DocLines',
  'Entry rows': 'EntryRows',
  'Document flow · trail': 'DocFlow',
  'Product loader': 'ProductLoader',
  'Code block': 'CodeBlock',
  'Log tail': 'LogTail',
  Button: 'Button',
  Field: 'Field',
  Input: 'Input',
  'Number input': 'NumberInput',
  Select: 'Select',
  'Checkbox · Switch · Radio': 'Checkbox',
  'Badge · Status pill': 'Badge',
  Tabs: 'Tabs',
  'Card · KPI tile': 'KpiTile',
  DropdownMenu: 'DropdownMenu',
  'Dialog · Sheet': 'Dialog',
  'Tooltip · Toast': 'Toast',
  'Table · Card list': 'DataTable',
  'Sidebar item': 'SidebarItem',
  'Pin input (OTP)': 'PinInput',
  'Empty · Skeleton · No access': 'States',
  'List toolbar · Filters': 'ListToolbar',
  'File picker · Media library': 'FilePicker',
  'API select': 'ApiSelect',
  'Rich text': 'RichText',
  'Date picker': 'DatePicker',
  Drafts: 'Drafts',
  'Core module page': 'ModulePage',
  'Top-bar search': 'HeaderSearch',
  'Organization switcher': 'OrgSwitcher',
  'View as banner': 'ViewAsBanner',
  'Approval steps': 'ApprovalSteps',
  'SaveBar · LeaveGuard': 'SaveBar',
  'ApprovalGate · NotificationChannels': 'ApprovalGate',
  'Page curtain': 'PageCurtain',
  'Modal host': 'ModalHost',
  Meter: 'Meter',
  'Motion pieces': 'MotionPieces',
  Charts: 'Charts',
  'Batch mode': 'BatchMode',
  'AppDialog · Record dialog': 'RecordDialog',
  'Help · How do I…': 'Help',
  'Report table · Chart builder': 'ReportTable',
  'Job progress · Job page': 'JobProgress',
  'Record link': 'RecordLink',
  'Extra tabs · a module\'s tab on another page': 'ExtraTabs',
  'List footer': 'ListFooter',
  'Card grid': 'CardGrid',
  'Permission matrix': 'PermissionMatrix',
  'Menu visibility tree': 'MenuVisibilityTree',
  'Sortable tree': 'SortableTree',
  'Avatar · AvatarStack': 'Avatar',
  'Grant dialog': 'GrantDialog',
  'Access gate': 'AccessGate',
  'Accent swatches': 'AccentSwatches',
  'Accent picker': 'AccentPicker',
  'Copy field': 'CopyField',
  'List rows': 'ListRows',
  'List card': 'ListCard',
  'Locked field': 'LockedField',
  'Organization accent': 'Accent',
  Icon: 'Icon',
  'Label · Textarea': 'Label',
  'App shell': 'AppShell',
  'Media thumb': 'MediaThumb',
  'Overview sections': 'OverviewSections',
  'Notification settings sheet': 'NotificationSettings',
  'Organization avatar · New organization': 'OrgAvatar',
}
