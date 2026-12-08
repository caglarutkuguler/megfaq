# Changelog

## 1.3.2

### Changed

- **The "Ask a question" form looks like the rest of your shop.** Fields, the consent box and the button use the theme's own styles (form-control, form-check, btn btn-primary) on Classic, Hummingbird and their child themes, and the FAQ page search box is the theme's input too. The module no longer sets its own grey background, borders or focus outline.
- **Mistakes are shown where they are.** Each field is checked before the question is sent; the message appears right under the field, is announced to screen readers and moves the focus to the first field to correct. Required fields carry an asterisk.
- **Easier to fill in.** The e-mail field opens the e-mail keyboard on phones, name and e-mail tell the browser what they hold, and for a signed-in customer they are filled in by the browser from the shop's customer data, so the product page itself carries no personal data and stays safe to cache.
- **One click, one question.** The send button shows "Sending..." and is locked once the form is sent.
- Controls are at least 44 px high; the update clears compiled templates and the combined CSS/JS cache.

## 1.3.1

### Fixed

- **The "a customer asked a question" e-mail now links to your back office.** The
  button that should open the module's configuration page had no address in front
  of it, so it did nothing. It now opens the configuration page of the module in
  your back office; if you are not signed in you are asked to sign in first, and
  PrestaShop asks you to confirm the link once.
- **The French version of the e-mails ships with the module.** Until now it
  existed only on shops where it had been created by hand. The shopper's "your
  question has been answered" e-mail is also available in French.

### Changed

- If the module cannot find your back office folder, the button opens your shop
  instead of a broken link.
## 1.3.0

### Added

- **An entry can belong to several shops.** With more than one shop, the entry
  form has a *Shops* checkbox list (the shops you may manage), so a shared
  answer is typed once instead of once per shop. A new entry starts with the
  shops of the current context ticked; an edit leaves the shops alone unless
  you change the ticks. The entry list has a new *Shops* column.
- **In All shops or a shop group the list shows, and you can edit, the entries
  of every shop in that selection.** A warning on the configuration page
  explains that settings saved there become the default for every shop without
  its own value.
- **Deleting an entry no longer removes it from shops outside your selection.**
  In a single-shop context an entry that also belongs to other shops is only
  taken out of this shop; it is deleted for good when no other shop holds it,
  and in All shops. The confirmation tells you which will happen.
- With one shop none of this appears.

### Fixed

- **Entries with no shop association were invisible.** Every storefront query
  joins the shop association, so an entry saved without a row there never
  appeared. The upgrade gives each such entry a row for the default shop. If
  some of those entries are published, they will now show on the storefront.
- On a multistore, the form could never put one entry in more than one shop:
  the shop list was read but nothing set it.

## 1.2.3

### Added

- The configuration page links to the free MEG Venture Updates module, which installs updates for this module in one click. The line is hidden once that module is installed.

## 1.2.2

### Security

- Configure writes (settings, entry save/delete/toggle) require POST. A GET
  carrying `submitMegFaq*` no longer mutates FAQ data or settings (CWE-352).

- **The ask form cannot be used to flood the shop's own mail any more.** The
  limit on questions per hour counts one e-mail address, and the address is a
  field in the form, so a script that changed it on every send was never limited
  by it - and every send made the shop e-mail the merchant. The notification is
  now capped at twenty an hour for the whole shop. Every question is still
  stored, still unpublished, and still counted by the badge on the Questions tab;
  only the mail about it stops, and only for the rest of that hour (CWE-770).

- **An employee who may only view the back office can no longer change this
  module.** PrestaShop opens a module's configure page on View permission alone
  and then asks the module nothing, so a read-only profile could delete entries,
  publish an unanswered question, or rewrite the settings. Writes from a profile
  whose Modules permission says it may not edit are now refused (CWE-862).

- **A question can only be about a product this shop sells.** On a multistore
  installation the ask form's product id was checked for existence but not for
  which shop it belonged to, so a question about another shop's product could be
  posted into this shop's queue - and the merchant's notification then named a
  product they have never sold (CWE-639).

- **The promo widget on the configure page will not follow a link the feed
  invents.** Addresses arriving in the feed were escaped for HTML, which makes
  `javascript:` safe to sit inside an attribute and exactly as dangerous to
  click. Only absolute `http`/`https` addresses are rendered now (CWE-79).

- `MegVentureAdsWidget` pins the feed host to megventure.com, disables HTTP
  redirects and restricts cURL protocols (CWE-918).

- The two files that were missing the "refuse a direct request" guard every other
  PHP file in the module carries have it back.

## 1.2.1

### Fixed

- **The FAQ page had no title of its own.** PrestaShop writes the title and
  the meta description of its own pages out of the Meta table; a module
  controller is not in that table, so the page inherited whatever the shop
  uses as its default and went out with the shop name in the tab and in the
  search snippet - in all eight languages. The one page in the module built to
  be handed to a search engine or an answer engine was the one page with
  nothing to say about itself. It now sets its own title and description. The
  title is the same string the heading and the breadcrumb already use, so the
  three cannot drift apart, and a search view keeps that title rather than
  carrying what the visitor typed into the tab (it stays noindex, as before).

### Tests

- `tests/FaqPageTest.php` grew four assertions: the page carries a title, it
  is the same one the heading and the breadcrumb use, it carries a
  description, and a search does not change the title. 65 assertions in all.

## 1.2.0

### Added

- **The FAQ page can be searched.** A search box at the top of the page
  filters the questions as you type. It looks in the question, the answer and
  the product name, hides everything that does not match, highlights the word
  in what is left, and says how many results there are. Up to ten results
  open on their own so the answer is on screen; more than that stay closed
  and you pick one - or type one more word.

  The search works with no script at all: the box is an ordinary form the
  server answers from `?q=`, which is also what a shared link to a search
  loads. A search address carries `noindex`, so it never competes with the
  page itself in a search engine.

### Changed

- **One row per product instead of one section per product.** The page used
  to open with a two-column list of every product that had questions, and
  then print every question under every product in full. On a shop with a
  few dozen products that was a long page with a long index on top of it,
  and product names of any length made the index itself hard to scan.

  Now the shared answers come first, expanded, and each product is a single
  collapsed row showing its name and how many questions it holds. Open the
  row to read them; the link to the product page sits at the end. A shop
  with only one group gets the plain list, with nothing to collapse. Deep
  links to a question (`#megfaq-12`) still work and open the row they point
  into.

- The page now declares its canonical address. PrestaShop gives module pages
  none, so until now the FAQ page had none either.

- The front stylesheet and script are registered with the module version as
  their cache key, so a browser holding the old copies fetches the new ones
  on its first visit after the upgrade. The upgrade script also drops the
  theme's combined-asset cache, which is keyed on file paths and would
  otherwise keep serving the old bundle.

## 1.1.1

### Fixed

- **The back-office icons turned into empty boxes on PrestaShop 9.** The 5
  icons the module draws for itself came from FontAwesome 4, which the back
  office shipped up to PrestaShop 8. PrestaShop 9 replaced it with Material
  Symbols Outlined, and FontAwesome now reaches the page only through
  `themes/default/public/theme.css` — a leftover of the old theme rather than
  anything the new back office asks for.

  An icon-font class does not name a picture; it selects a private-use code
  point that means nothing without that exact font file. So the moment the
  font is not there the browser has nothing to fall back to and draws a
  placeholder box. That makes the failure abrupt rather than gradual, and it
  shows up first on a page load with a freshly cleared asset cache.

  The icons now come from the set the core loads for its own interface, where
  the icon name is the element’s text rather than a class. They are sized
  down from its 24px default and set back to inheriting the surrounding text
  colour, so they sit exactly where the FontAwesome ones did. Nothing in the
  interface moves or changes name.

## 1.1.0

### Added

- A single review-request line on the module's own configuration page. It
  appears at the earliest 21 days after installing, asks once for a short
  review on megventure.com, and disappears forever after a click, a
  "No thanks", or three unanswered views. It makes no outbound request of any
  kind and stores nothing beyond three prefixed configuration values, which
  uninstalling removes.

## 1.0.0

First release.

### Installing on a database that has been restored

Two of the install steps write a new row to a PrestaShop table rather than to
one of ours: registering a hook the shop does not have yet, and writing the
default settings. On a database restored from a backup that lost an
AUTO_INCREMENT somewhere, those writes fail, and the module manager reports the
whole install as `PrestaShop could not install this module` with nothing to go
on.

The install now says which step failed, in the back office log and in the PHP
error log, and it no longer refuses to install over the two failures that do not
matter:

- The two GDPR hooks are optional. Without them the module cannot answer an
  export or erasure request, which is worth a warning and is not worth blocking
  the install for.
- A setting that will not save is not fatal either, because `getSettings()`
  falls back to the same defaults the installer writes. The merchant can save
  the settings screen later and it will take.

Failing to create the module's own three tables is still fatal, because nothing
works without them.

### What it does

- **An answer can belong to one product or to all of them.** This is the whole
  design. Most FAQ modules make a merchant write the same answer once per
  product; a shop with forty products writes it twice and gives up. Here an
  entry with no product id appears on every product page and in the shop section
  of the FAQ page, and a product's own entries appear above them.

- **Shoppers can ask.** A question from a product page arrives unpublished, with
  no answer, in the same list as everything else - because a question and a FAQ
  entry are the same thing at two stages of one life, not two kinds of record.
  Writing the answer and publishing it is what turns one into the other, and
  that is also the moment the shopper is told, rather than on receipt, which
  tells them nothing.

- **One FAQ page.** Shared answers first, then a section per product with a link
  back to it. A question answered on a product page is only findable by someone
  already on that page; this is the page you can hand to a search engine, an
  answer engine or a customer.

- **Translated at the shop's own pace.** Each entry holds a question and answer
  per language. Nothing is machine-translated on the merchant's behalf. An entry
  with no complete translation falls back to the shop's default language rather
  than disappearing - otherwise a shop that translates over several months has
  an empty FAQ page in seven languages until the last day. The fallback takes
  question and answer together, from the same language: a Polish question above
  an English answer reads as a mistake and leaves the shopper unsure the answer
  is even about their question. Merchants who prefer the entry hidden until it
  is translated can switch the fallback off.

- **A FAQ page per language, and a short address that leads to it.** The page
  exists once per language, at that language's own address, and the settings
  screen lists all of them rather than the one belonging to whichever language
  the employee happens to be working in.

  `/faq` without a language prefix also resolves, which is convenient and, left
  alone, quietly damaging: the same content would answer at two addresses, and a
  crawler arriving at the short one carries no language cookie, so it would only
  ever see the default language there. So the short address stays usable - type
  it, share it, print it - and hands the visitor to their own language's page
  with a 302. One indexable, hreflang-able address per language, nothing
  duplicated.

- **The product is chosen by name, not by id.** Attaching an entry to a product
  used to mean leaving the screen, finding the id, coming back and typing it,
  and a typo produced an entry attached to a product nobody meant. It is a list
  now, with the shared option named for what it does rather than shown as `0`.
  A catalogue too large for a list falls back to the id field and says why. An
  entry whose product has since been deleted keeps that product in the list, so
  saving does not quietly turn it into a shared answer.

- **Everything server-rendered.** The accordion is a `<details>` element, so the
  text is in the HTML from the first byte, selectable, findable with the
  browser's own search, and readable by anything that fetches the page - whether
  or not any JavaScript runs.

### What it deliberately does not do

- **No FAQPage structured data.** Google stopped showing FAQ rich results on
  7 May 2026 and removed the documentation on 15 June 2026. The markup is not
  penalised, it is simply ignored, and shipping it would let the module claim a
  search feature that no longer exists. The content is what still works.

- **No machine translation, no invented answers.** An entry the merchant has not
  written in a language is absent in that language rather than approximated.

### Privacy

A question carries a name and an address, so the module answers both GDPR hooks.
Export returns the questions asked from an address. Erasure blanks the asker -
name, address and customer id - and leaves the answer, which is the shop's own
writing and which other shoppers are relying on.
