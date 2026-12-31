# 4 · Translations

Every word a user reads (web, phone, API messages, validation and errors) is translated. Bootbox speaks English and Swahili; the languages are a product's setting (P145): a language is its folder of words, so a product adds one by adding folders (below).

## The rules

1. **English is the default and the fallback.** API: `config/app.php` `fallback_locale = en`. Web and phone: vue-i18n `fallbackLocale: 'en'`.
2. **Every key has English words.** A key with no English, a key the code asks for that English does not have, or a line in another language with no English line fails the tests:
   - API: `tests/Feature/TranslationRulesTest.php`
   - Web: `tests/unit/translationRules.spec.ts` and `npm run i18n:check` (also in `tests/unit/i18nCheck.spec.ts`)
3. **A line not yet in a language shows its English**, never the key. That is allowed and tested; `npm run i18n:check` and the API test output list such lines so they get translated.
4. **Placeholders and plural forms must match** between English and each other language (`{n}` on the web, `:name` on the API).

## Adding a language

A language is a folder named by its code, in each part that shows words:

| Part | Folders |
| --- | --- |
| API | `api/lang/<code>/` (and a module's `Lang/<code>/` where it has its own words) |
| Web | `web/src/app/i18n/locales/<code>/` and each `web/src/modules/<module>/locales/<code>/` |
| Phone | `phone/ui/src/app/i18n/locales/<code>/` and each module's `locales/<code>/` |

Each part's own folder has a `language.json` that names the language in its own words and gives the tag its dates and numbers are written with: `{ "name": "Kiswahili", "intl": "sw-TZ" }`. The API's also lists the short month names an export writes (`"months"`; English's when it has none). The language then appears wherever languages are offered (the phone's Language, the organization's **Language** setting), the API accepts it (`?lang=`, `Accept-Language`) and reports, imports and exports take it (`App\Platform\Support\Languages`; on the web and phone, `languages` from `@/app/i18n`). Copy the English files to start; a line left in English shows English. `npm run make:module` writes each new module's words in every language the web app has.

## Where the words live

| Side | English | Swahili | Used as |
| --- | --- | --- | --- |
| API, shared | `api/lang/en/*.json` and `*.php` | `api/lang/sw/…` | `__('messages.created', ['resource' => 'Task'])`; validation messages from `validation.php` |
| API, a module's | `<module>/Lang/en/<group>.json` or `.php` | `<module>/Lang/sw/…` | `__('reports.total')`: the group is the file's name, wherever it sits |
| Web, the app's own | `web/src/app/i18n/locales/en/<namespace>.json` | `…/sw/<namespace>.json` | `t('shell.signedOut')` |
| Web, a module's | `web/src/modules/<module>/locales/en/<namespace>.json` | `…/sw/…` | `t('tasks.form.save')` |

The file's name is the namespace. A module's namespaces belong to it: moving the module moves its words. On the API, `lang/` keeps what serves no single module (`messages`, `mail`, `terms`, `exports`, the framework's `validation`); a module's file of the same name as a shared one adds its keys to it.

**A module's configuration** sits beside its words, in `<module>/Config/<name>.php`, read as `config('<name>.…')`. A file of the same name in `api/config/` wins key by key, so a product changes a setting without editing the module.

## A product's words (P147)

A bus company calls its locations depots; a school group calls its organization a trust. The platform names its two key nouns, **organization** and **location**, through *terms*, and a product renames them once instead of editing the platform's messages.

**The terms.** Each part has a `terms.json` (`web/src/app/i18n/locales/{en,sw}/`, `phone/ui/src/app/i18n/locales/{en,sw}/`, `api/lang/{en,sw}/`) with each term's three forms: `location`, `locations`, `aLocation` and `organization`, `organizations`, `anOrganization`. A platform message that means an organization or a location links the term instead of saying the word, always braced so the punctuation after it stays its own:

```json
"saved": "@:{'terms.location'} saved.",
"search": "Search @.lower:{'terms.locations'}",
"empty": "@.capitalize:{'terms.aLocation'} has no users yet."
```

The API spells the links out the same way (`App\Platform\Support\Words`, read by the translation loader and by exported files). A message where the word means something else (the device's position) keeps the plain word and is listed in the test that otherwise fails on it: `web/tests/unit/terms.spec.ts`, `phone/ui/tests/unit/terms.spec.ts`, `api/tests/Conventions/PlatformNamesItsTermsTest.php`.

**A product's words** live in files Bootbox never writes: `src/product/words/{en,sw}.json` in the web and phone apps, `lang/product/{en,sw}.json` in the API.

```json
{
  "terms": { "location": "Depot", "locations": "Depots", "aLocation": "a depot" },
  "messages": { "locations.details.saved": "Depot saved, with its buses." }
}
```

A sentence the platform's code answers with is written there in English inside `__()`, and is its own key. Its other languages are in `Lang/sw.json` of its module (`lang/sw.json` when several modules say it), and `Lang/en.json` has a line only when the sentence names a term, so that a product's own name reaches it. Never put one together in the code (`"…{$name}…"`): give it placeholders, `__('Used by :count records.', ['count' => $n])`. `SentencesAreTranslatedTest` fails on a sentence that has no Swahili. A message to another user is built in the language that user chose, else their organization's, with `UsersModel::inTheirLanguage($userId, fn () => …)`.

`terms` renames a term in every message that links it; `messages` replaces a whole message by its key (an API key starts with its group: `messages.not_found_here`), for a sentence the term alone does not fit. A message the API writes out in English in its code (`'Record created successfully'`) is its own key: `"messages": { "Record created successfully": "Saved." }` replaces it, because every response's message goes through `__()` (`Helpers::said()`). A product's message wins over the platform's; both are read at start and nothing is copied, so Bootbox's later changes to its messages still arrive. `new_product.py --location "Depot, Depots, a depot"` writes the English file in every part (chapter 9).

**Only English is needed.** A product's other languages are its developer's to add: a term or message the product leaves out of `sw.json` (or no `sw.json` at all) keeps the platform's Swahili, never English. The rule that every language has English's keys covers the platform's messages, not a product's words.

**A word of the product's own needs English first.** A key the platform does not have, such as the menu title of a product's own module (the API's menu titles are `lang/{en,sw}/menus.json`, read by `MenuWords`), goes in `en.json` and then in any other language, because English is the fallback of every language:

```jsonc
// lang/product/en.json
{ "messages": { "menus.Clients": "Clients" } }
// lang/product/sw.json
{ "messages": { "menus.Clients": "Wateja" } }
```

With `sw.json` alone the API's `ProductWordsTest` fails: `sw: messages.menus.Clients is not a platform message. A word of the product's own (its module's menu title) needs its English too: add it to lang/product/en.json`.

**Checks.** A product's words file fails its part's tests when it names a message the platform does not have (in the API, one its `en.json` does not give either) or gives a term without all three forms (`tests/unit/productWords.spec.ts` in the web and phone apps, `app/Platform/Support/Tests/ProductWordsTest.php` in the API).

### A language the platform does not have

A product adds a language with its words file alone: `src/product/words/<code>.json` that names it,
`{ "language": { "name": "<its name in its own words>", "intl": "<its Intl tag>" }, "messages": { … } }`. The language
menu lists it; what the product translates shows in it, and everything else in English. A whole translation of the
platform is still a folder per module (Adding a language, above).

### Offering only some languages

A product whose own words are not translated yet offers only the languages it is ready in: it lists their codes, its main one first, in `web/src/product/languages.json`, `phone/ui/src/product/languages.json` and `api/lang/product/languages.json`, the same in each: `["en"]`. A new product gets the files from `new_product.py --languages en`. <!-- guide-paths: allow (a product's own files) -->

- The language menu (gone when there is one language), the language an app starts in, the organization's **Language** setting, the names of statuses and everything the API accepts, writes and mails follow the list. Without it, every language with words is offered.
- A user who had chosen a language taken off the list sees the main one. Their choice stays on their profile, so it counts again when the language comes back.
- The words of the others stay in the code, and English still fills in a missing message, also when English is not listed.
- After a change, build the web app and the phone app again; phone users have it with their next update.
- The platform's own unit and API tests run with every language, whatever the product lists; one of them fails when the list names a language that has no words.

## Dates and numbers

They follow the language through one place: `intl()` from `@/app/i18n` (web and phone) gives the current language's Intl tag, from its `language.json`, and every `toLocaleDateString()`, `toLocaleString()` and `Intl` formatter takes it: `new Date(iso).toLocaleDateString(intl(), { day: 'numeric', month: 'short', year: 'numeric' })`. A screen picks the format (its options), never the language: `tests/unit/formats.spec.ts` fails on a tag written in a file (`'en-GB'`), a language check (`locale.value === 'sw'`) or a formatter left to the browser's language. The module generator writes it that way.

## The user's language

The user chooses their language from the avatar menu on the web (one item for each of the product's languages, when it has more than one) or under Profile, Language on the phone. The choice is kept on their profile (`users.language`, `PUT /profile/language`), so both apps speak it, and so does mail to them (`UsersModel::preferredLocale()`).

Each app starts in the language chosen on that device (`bootbox.language` on the web), else the first of the device's own languages the product offers, else its main one (English without a list); the profile's choice replaces it once the profile arrives (`setLanguage()` in `web/src/app/i18n/language.ts`, `setLang()` in the phone's `systemLang.ts`). Every request carries the language the app shows as `Accept-Language` (`apiContext.language`).

The API answers in the first of these the product has (`SetLocaleMiddleware`), so error, validation and success messages arrive already translated:

1. `?lang=`;
2. the signed-in user's choice;
3. `Accept-Language`;
4. the organization's **Language** setting (applied once the organization is known, by `ResolveOrganizationMiddleware`);
5. English.

## Exported files

CSV headers the API writes use the web's words: `node scripts/export-strings.mjs` (in `web/`) copies the keys listed in its `EXPORT_KEYS` to `api/lang/<code>/exports.json` for each of the web's languages, and a test fails when the copy is stale.
