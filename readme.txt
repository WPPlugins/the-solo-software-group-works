=== The Solo Software Group Works ===
Contributors: leifingson
Tags: crm, invoicing, bookkeeping, accounting, contractors
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.3
Stable tag: 3.1.2
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A self-hosted CRM and bookkeeping app for contractors and freelancers: quotes with e-signature, invoices, jobs, and the books, on your own site.

== Description ==

[youtube https://www.youtube.com/watch?v=483ckn_-7Ak]

Works, from The Solo Software Group, is a CRM and a bookkeeping app
that run entirely on your own WordPress install. Your client records
and your books live in your database on your host. Nothing is
uploaded to us, there is no account to create, and no usage data is
sent anywhere.

It is built for the person who runs a small service business and
does their own paperwork. It comes as two apps on one set of records,
and you switch between them from the header:

* **Works CRM** runs the work: clients, quotes your client signs on
  their phone, jobs, invoices they pay by card, reminders, and a
  calendar.
* **Works Books** keeps the books from those same records: every
  invoice and payment posts to the ledger on its own, and expenses,
  mileage, bills, sales tax, and 1099s sit beside them, with the
  reports an accountant asks for. If your books are in QuickBooks
  now, your customers, vendors, open invoices and bills, and opening
  balances come over from its exports.

The client calls, you send a quote, they sign it, you do the work,
you send the invoice, they pay it by card, the payment posts to your
books, and the whole trail stays in one place.

= Works CRM =

**Clients**

* Residential and business clients, each with contacts, addresses,
  files, and a full activity history
* Company relationships: which contact works for which business
* Import from CSV, XLSX, ODS, or vCard, and export back out

**Quotes and estimates**

* Line items, taxes, discounts, deposits, optional items, and terms
* Custom proposals: free-form documents beyond quote and estimate
* A public link the client opens on any device
* E-signature on the page, or signed in person on your own device
* Change orders against an accepted quote, with a redline showing
  what moved
* The Library: the products and services you sell, and presets of
  any quote, job, or invoice, applied to the next one in one tap

**Invoices**

* One-off invoices, created from a quote or from scratch
* Card payment through Stripe Checkout on the client's link
* Receipts, partial payments, adjustments, and refunds
* Receipt and refund records the client can open any time

**Jobs and tasks**

* Projects with tasks, cost tracking, files, and notes
* Meetings proposed to the client, accepted or rescheduled on their
  link, with calendar files

**Calendar**

* Your meetings, project dates, task due dates, bills due, and sales
  tax filing dates in one calendar, as an agenda, a day, a week, or a
  month
* Today and the week ahead on the dashboard
* A private feed you can subscribe to in Google, Apple, or Outlook
  calendar, and an .ics download

**Notifications**

* Email templates for every step: proposal sent, viewed, accepted,
  invoice sent, paid, receipt, meeting booked, and more
* Merge tags, your own wording, your own sign-off
* A queue you can see, with a log of everything that went out

**Reminders and follow-ups**

* Proposal expiry reminders and follow-ups
* Project and task reminders
* Overdue invoice reminders and late fees
* All on your site's own schedule; nothing is sent to an outside
  service

= Works Books =

**The ledger**

* A chart of accounts made for the way the business files its taxes,
  with journal entries, and months you close and lock
* Invoices and payments post to the ledger on their own, so nothing
  is entered twice
* A month-end checklist that says what is left before the month is
  locked
* A setup wizard that needs two answers and one press to start: how
  the business files its taxes, when the books start, and Create
  chart

**Expenses, mileage, and bills**

* Expenses, each with its category and the account it was paid
  from
* Trips logged by the mile, at the mileage rate for the year
* Vendors and their bills, paid by hand, with due dates from each
  vendor's terms
* Bills due on the calendar, with a reminder before each

**Sales tax and 1099s**

* Sales tax rates by agency, filing periods, and what each period
  owes, with the due date on the calendar and a reminder before it
* 1099 tracking for contractors, with an export to file from

**Reports**

* Profit and loss, the balance sheet, cash flow, the trial balance,
  the general ledger, the agings, and a Schedule C summary, on a cash
  or an accrual basis where it applies, to print or download
* The accountant package: a period's reports in one download for
  whoever does your taxes

**Move from QuickBooks**

* Customers, products and services, unpaid invoices, the chart of
  accounts, vendors, unpaid bills, and opening balances, imported
  from QuickBooks exports
* Each section shows what a file holds before you import it, and a
  later trial balance can be set beside the books to see that they
  agree

= Everything else =

* A dashboard for each app, with the panels in the order each person
  keeps, and a setup checklist that tracks what is left to configure
* A setup wizard; company name is the only required field
* Activity log, message log, and an append-only consent ledger
* Branded sign-in at /tssg on your own site

= The Solo Software Group Works Pro =

The Solo Software Group Works Pro is a separate plugin, sold from
thesolosoftwaregroup.com. It adds recurring invoices, credit notes,
text messaging through your own Twilio account, campaigns and promo
codes, surveys and testimonials, recurring services with visit
schedules, service plans, bulk sending, team seats, and an
assistant. In Works Books it adds bank statement import with
matching and reconciliation, a cash outlook, a receipt inbox, and
bills and expenses that repeat on a schedule.

Both editions share the same database tables, so upgrading keeps
every client, quote, invoice, file, and entry in the books you
already have: upload the
Pro plugin and activate it, and this plugin steps aside on its own
(it deactivates itself, never the other one). Nothing
in this free plugin is locked, trial-limited, or waiting on a
purchase; a card on the dashboard and a link on the Plugins screen
point to the paid plugin.

== Installation ==

1. Install through Plugins > Add New Plugin, search for "The Solo
   Software Group Works", and click Install Now. Or upload the zip,
   or copy the plugin folder into /wp-content/plugins/.
2. Activate it on the Plugins screen. Activation creates the
   plugin's own database tables and seeds its stock notification
   templates.
3. The first admin page load opens the setup wizard. Company name
   is the only required field, and it starts as your site title;
   everything else can be skipped and changed later under The Solo
   Software Group Works > Settings.
4. Optional: add Stripe keys under Settings > Integrations to take
   card payments on invoices.

WordPress 6.4 or newer and PHP 8.3 or newer are required.
Permalinks must not be set to Plain: the public proposal, invoice,
and meeting links are rewrite rules.

== Third-Party Services ==

This plugin connects to outside services only after you configure
them: Stripe, and the mail server your business mailbox is on. Until
then it contacts nothing, apart from the one reachability check
described below.

**Stripe** processes card payments through Stripe Checkout. You
supply your own Stripe account credentials. When a client pays,
the invoice amount, currency, and reference are sent to Stripe,
and the client completes payment on a page hosted by Stripe. When
they return, the plugin asks Stripe whether that checkout was paid
and records the answer; a Stripe webhook can deliver the same
confirmation if you set one up. No card details ever pass through
this plugin or your server. Your Stripe account is your own
relationship with them.
Service: https://stripe.com
Terms: https://stripe.com/legal/ssa
Privacy: https://stripe.com/privacy

The setup wizard's environment check makes one request to
api.stripe.com to confirm your server can reach the internet over
HTTPS. It sends no data.

**Your mail server** sends the site's email once you connect your
business mailbox under Settings > Mail. The plugin signs in to the
server you choose, over TLS with its certificate checked, and hands
it each email the site sends: the recipient, the subject and the
message. The mailbox's password is stored encrypted in your
database. To find that server, Set up automatic email looks up your
email domain's mail records through your server's own DNS resolver
and asks your domain for the settings file mail apps read (for
example.com, https://autoconfig.example.com/mail/config-v1.1.xml);
the checkup reads the same domain's SPF, DMARC, MX and name server
records the same way when you run it, with the SPF records of the
mail servers your domain's record names or your web host sends
through. If your mail is with a provider such as Google, Yahoo,
iCloud, Zoho Mail or Fastmail, the server is that provider's, under
your own account and its terms. Nothing passes through The Solo
Software Group.

= Fonts =

The plugin's typefaces (Outfit and Cormorant Garamond) are bundled
with the plugin under the SIL Open Font License. Nothing is loaded
from a font service.

= Bundled libraries and data =

* Cropper.js 2.2.0 (image cropping), MIT License,
  https://github.com/fengyuanchen/cropperjs
* illuminate/view, illuminate/container and illuminate/events (the
  Blade template engine), MIT License, with the packages they
  depend on, all MIT License: illuminate/bus, collections,
  conditionable, contracts, filesystem, macroable, pipeline,
  reflection and support; symfony/clock, finder, translation,
  translation-contracts, deprecation-contracts, polyfill-mbstring,
  polyfill-time and polyfill-php83 through polyfill-php86; psr/clock,
  container and simple-cache; doctrine/inflector; voku/portable-ascii;
  carbonphp/carbon-doctrine-types
* openspout/openspout (spreadsheet import and export), MIT License;
  one component under the Apache License 2.0, whose licence text
  ships with it
* nesbot/carbon (dates), MIT License
* Outfit and Cormorant Garamond typefaces, SIL Open Font License
* The US ZIP code table, from SimpleMaps US Zips, CC BY 4.0,
  https://creativecommons.org/licenses/by/4.0/

Each ships with its licence text, and the unminified source sits
next to any minified file.

= Privacy =

Client records stay in your WordPress database. Public links carry
an unguessable token and are marked noindex. A personal calendar
feed is off until you turn it on in My Profile; its address is a
private, unguessable link, and its events carry titles only unless
you switch on client names and addresses. Regenerate or turn off the
feed and the old address stops working. The plugin sends nothing to
The Solo Software Group: no telemetry, no usage statistics, and no
error reports.

Terms of Service: https://thesolosoftwaregroup.com/terms-of-service/
Privacy Policy: https://thesolosoftwaregroup.com/privacy-policy/

== Frequently Asked Questions ==

= Does my client data leave my server? =

Not unless you set up card payments. Then the invoice amount,
currency, and reference go to Stripe when a client pays.
A calendar feed you turn on sends the schedule your calendar shows
you to the calendar app you subscribe it in.
Everything else stays in your own database.

= Do I need a Stripe account? =

Only to take card payments on invoices. Without one, invoices still
send and you record payments by hand.

= Can clients sign a quote on their phone? =

Yes. The public link carries a signature field: the client types
their name to sign, and the signature, the time, and the address
it came from are stored with the quote.

= Can I text clients? =

Text messaging is a feature of The Solo Software Group Works Pro.
The free plugin sends email when you act (send a quote, send an
invoice, book a meeting), and it also sends the follow-up, expiry
and overdue reminders and the project and task reminders you
configure, on your site's own schedule.

= Will I lose anything if I upgrade to The Solo Software Group Works Pro? =

No. Pro is a separate plugin that uses the same tables. Download
the zip from thesolosoftwaregroup.com/download/, upload it under
Plugins > Add New Plugin and activate it; this plugin sees
Pro is active and deactivates itself, and every record is where you
left it. A notice then points you to the license box. Deleting the
retired free plugin afterwards removes nothing while Pro is active.

= Can I bring my books over from QuickBooks? =

Yes. Export the lists and reports from QuickBooks and import them
under Settings > System > Move from QuickBooks: customers, products
and services, unpaid invoices, the chart of accounts, vendors, unpaid
bills, and opening balances. Each section shows what a file holds
before you import it, and a later trial balance can be set beside
the books to see that they agree.

= What happens if I uninstall? =

Nothing is deleted by default. Deleting the plugin from the Plugins
screen leaves your tables, settings, and uploaded files in place,
so a reinstall picks up where it left off. Settings > System > Data
has a checkbox to delete everything on uninstall if that is what
you want.

= Where do I get help? =

Ask in this plugin's support forum on WordPress.org. The plugin has
no built-in support form and sends nothing to its maker.

= Does it work on multisite? =

Each site gets its own tables and settings. Uninstall cleans up per
site when the delete option is on.

== Screenshots ==

1. Works CRM on a computer: the client list, with every client,
   residential and business, by status.
2. Works Books on a computer: profit and loss, posted from the
   invoices, payments, bills, and expenses already in Works.
3. Works CRM on a computer: the quote editor, with line items, tax,
   a deposit, and the totals.
4. Works Books on a computer: the dashboard, with taxes due, bills
   due, and the month's close.
5. Works Books on a computer: a vendor's bill, with its due date
   from the vendor's terms and its payment recorded.
6. A quote as the client sees it on their phone, ready to sign.
7. An invoice as the client sees it on their phone, with the button
   that opens Stripe Checkout.
8. Works CRM on a phone: a business client's record.
9. Works Books on a phone: the accounts receivable aging, with the
   first column held as the table scrolls.
10. Works Books on a phone: the month-end checklist, which ends in
    locking the month.

== Changelog ==

= 3.1.2 =
* Works has addresses you can type or keep on your home screen:
  yoursite.com/tssg/crm opens Works CRM and yoursite.com/tssg/books
  opens Works Books. Each asks you to sign in first if you are not,
  then takes you where you were going.

= 3.1.1 =
* The email window opens with Sending as, the name and the address
  the email leaves from, and the email step of Send Notifier says the
  same, with where a reply will come. Send and Schedule stand side by
  side across the foot, half each, with Discard under them, and a
  field brought into view stops above them.
* In the email window, To, Cc and Bcc put a name that matches ahead
  of an address that does, a text file attaches, and a saved reply
  greets someone with no name on record as "there".
* Every email Works sends, the automatic ones included, carries a
  plain-text copy beside its designed one, with a table's cells kept
  apart, for the mail apps and filters that read only that.
* A mailbox whose server refuses it says what went wrong in a plain
  sentence first, then the server's own words under The server said,
  on its row and over an email that did not leave.
* An unsubscribe, and an opt-in given again, is written on the
  client's activity. The Clients list shows a business's primary
  contact's email and phone where the business has none of its own.
* The email editor no longer calls unknown the tags only a sent email
  fills, and a queued message's condition reads in words of its own
  kind.
* In the email window, To, Cc and Bcc search as a name is typed, and
  a long To or Cc line folds between people. The email editor's +
  opens Insert, which puts a block after the one the caret is in.
* Settings > Mail opens with Automatic emails send from, which holds
  the mailbox with the From name, From address, Reply-To and Backup
  From. Hourly sending limit is a section of its own. Mail setup's
  Test step says to look in spam too, and where a test that landed
  there leads.
* Every select and text field wears the same corner and rim. Every
  window's X is a white cross on a circle, a window with a form can
  be swiped away on a phone, and the buttons at the foot of every
  window are one size. The gold W in WordPress's bar is hidden while
  a window is open.
* A client's page: Send Email leads the Actions, with a menu of Write
  a new email and the email notifiers the client can be sent. It lists
  only what can be sent now, and with nothing to send it stays greyed
  with the reason under it. An envelope beside a home client's Email
  Address and a business's Company Email writes to that address,
  greyed while it reads Bounced.
* An email a person wrote shows on a record's page only to the people
  on the mailbox it went through, and what Works sent on its own shows
  to whoever may open the record. A record's Conversation panel shows
  the three newest emails and See all, with its automatic emails as
  one row that opens in place.
* On a phone a window, the email window among them, rests on the
  keyboard, so no strip of the page shows under Send and Schedule.
* On a phone the email window opens with the keyboard up and To
  ready to type in, and the AI button waits in its top bar.
* Fixed: the Default Email Signoff keeps its lines, and a saved reply
  goes above the signature, one with an apostrophe or an ampersand in
  it included. On a notifier's page, a change in Write followed at
  once by a reload is kept. Settings' browser tab reads Settings, and
  the saved replies list leaves no empty bar under the words while it
  is closed.
* Security: only a Works Admin or a WordPress administrator can be
  the business's owner, and an owner who loses that role or whose
  account is deleted no longer gets the business's notices. A
  refusal that repeats an address no longer holds the domain's email
  for an hour.

= 3.1.0 =
* Notifier emails are written in a block editor of Works' own, with
  Write, HTML and Preview. The words on a button and in a table's
  cells change in place, a paste from a word processor keeps its
  bold, italic and links and nothing else, and Preview shows the
  email as it will arrive. A stock email saved untouched stays
  exactly as it was.
* Send Email on a client, a quote, an invoice and a job opens one
  email window with the client in To. It takes attachments, your
  signature and saved replies. A draft saves as you type and waits
  on the record it was started from. Send has ten seconds of Undo,
  and Schedule sends at the day and time you pick. The record's
  Conversation panel shows the emails Works sent.
* Send Notifier on a record opens one box: pick the notifier, change
  its words for this send if you like, and confirm before it goes.
* This is promotional: an email to one client that sells is marked
  with a switch in the email window, and it leaves with your postal
  address, the client's own unsubscribe link and one-press
  unsubscribe. A client who opted out of marketing email is named
  under To, and a promotional email is not sent to them.
* The meeting box takes a length and details, and The client already
  agreed puts the meeting on the calendar at once and sends the
  client its confirmation in place of a request.
* Under the From address, Settings > Mail says in plain words which
  address your clients are given as your business's.
* Emails an hour starts empty, and Works keeps under your host's own
  limit. On Bluehost it sends up to 160 an hour from your domain, a
  fifth under the 200 Bluehost takes, so your phone and mail app keep
  room. On another host it sends until the host says your domain has
  sent enough for the hour, then waits out the hour with nothing lost,
  and from then on stays a fifth under what the host allowed.
  Settings > Mail says how to send more an hour: ask your host to
  raise its limit, then type the new figure there.
* Carbon, a date library the template engine brings, is updated to
  3.15.2 for two reports of slow handling of crafted input, in
  functions Works does not call.

= 3.0.5 =
* A bounced address is remembered. When the mail server your mailbox
  is on refuses an email because the address does not exist, the
  client or contact reads Bounced under that email, with the day,
  and the client's activity keeps the server's own words.
* Nothing is sent to a bounced address until someone presses Try
  again beside it. An automatic email is listed in Messages as
  skipped, and where it came of something you just did, a new
  client's welcome or a payment's receipt, Works says so as it
  answers. Send Invoice, Send Proposal, a meeting request, Send
  Notifier and a resend say why nothing was sent. Try again clears
  the mark and sends nothing itself. A full mailbox, or a server
  that judged an email spam, marks nothing.
* The checkup's SPF row knows a web host that sends its customers'
  mail out through servers of its own, as Bluehost does. Those are
  the servers a receiving server sees, so a record that names only
  your website's server now reads Needs fixing, with the record
  that names them.
* The checkup knows Zoho Mail's SPF record in each of Zoho's regions:
  the United States, the EU, India, Australia and Japan. Outside the
  United States it used to say it could not tell. A record that
  names one.zoho.com, which Zoho offers a business that uses several
  of its services, now passes.

= 3.0.4 =
* Mail setup is now Set up automatic email, named for what it sets
  up: the mailbox the emails Works sends on its own (invoices,
  reminders and notices) leave through. Its steps are Domain,
  Mailbox, Test, Checkup and Done, and it leads back to where you
  opened it: the setup wizard, the dashboard or Settings.
* The Domain step shows your domain with Change, and says who
  handles its email and what that means for the next step. The
  field has an @ in front of it, and an @ typed into it is dropped.
* The Mailbox step shows the mailbox your email leaves through as
  Settings > Mail does, with Change mailbox and Keep. Connect and
  Send test email are one wide button across the card.
* Test and Checkup say Optional beside their titles. Next goes on
  without them, and Skip is gone.
* The checkup: every row has What is this?, which says what it
  checks. A record to paste says where your domain's DNS is
  managed, with a link to the steps of Bluehost, Namecheap,
  Hostinger, SiteGround, Cloudflare or GoDaddy where one of them
  manages it. A domain with two SPF records is given one record to
  put in their place, and one with two DMARC records, or a DMARC
  record with no policy, the one record it should have. The checkup
  runs again by itself when another mailbox becomes your default.
* Settings > Mail shows Change mailbox, Disconnect and Send a test
  email under the mailbox your email leaves from, and its checkup is
  the one the Checkup step shows.
* The steps stand on one line at a desk, where Done used to sit
  alone under the other four; the setup wizard's nine stand as five
  and four.
* A From address at Gmail, Yahoo or Outlook is refused with the name
  of the button that fixes it: Set up automatic email, or Change
  mailbox once a mailbox is your default.
* The Done step lists a test email as soon as it is sent, even when
  you moved on while it was sending.

= 3.0.3 =
* Mail setup: your site's email (quotes, invoices, receipts and
  reminders) can now leave through your own business mailbox,
  signed in to its mail server, instead of your web host's mailer,
  so it is far less likely to land in spam. Setup finds where your
  domain's email lives, connects the mailbox, sends a test to an
  address you name, and runs the checkup. It opens from Settings >
  Mail, the setup wizard and the setup checklist.
* The checkup reads your domain's SPF, DMARC and MX records and your
  From address, says in plain words what each means for your mail,
  and gives you the record to paste at your host where one is
  missing. It replaces the spam guide.
* Settings has a Mail tab. It opens on the mailbox your email
  leaves from, with Change, or on Set up Mail until there is one.
  The From name, Reply-To and From address move there from
  Communication, and while a mailbox sends your email the From
  address is its backup. The checkup is folded to a bar that shows
  at a glance what passed, and an hourly limit keeps your mail under
  your host's cap. A new From address at a free mail service, such
  as gmail.com, is refused, since mail your site sends as it lands
  in spam.
* An email your mail server refuses for its address is marked Bounced
  in the message log, so a mistyped address shows as one.
* Background tasks: a visit another plugin stops before WordPress
  has finished loading, such as one a security plugin's firewall
  blocks, no longer ends in a fatal error from Works.
* Tested with WordPress 7.2.
* On PHP 8.5 and later, uploading a file, a logo, a photo or an import
  no longer writes a deprecation notice to your site's error log.
* Works' screens no longer call a jQuery function that jQuery 4
  removes, ahead of the jQuery 4 update WordPress plans for 7.3, and
  the browser console no longer shows jQuery Migrate's warnings on
  them.

= 3.0.2 =
* Keeps this edition's version in step with Pro; nothing in the free
  edition changes.

= 3.0.1 =
* A quote's estimated total, under its optional items, shows in your
  site's own number format, with its thousands separator, like every
  other figure on the page. It read $8050.70 where the page said
  $8,050.70 elsewhere.

= 3.0.0 =
* Works Books, the accounting app, joins the CRM. It keeps your books
  by hand, posted from the invoices and payments the CRM already
  holds, and a Works Admin sets it up from the dashboard with two
  answers and one press.
* Books holds expenses and mileage, bills and vendors, sales tax by
  agency and the 1099s, a month-end checklist that ends in locking the
  month, and the reports an accountant asks for, with a package to
  hand them over.
* Move from QuickBooks, under Settings > System: customers, products
  and services, unpaid invoices, the chart of accounts, vendors,
  unpaid bills and opening balances come in, and nothing is imported
  twice. Invoices that come in this way send no reminder and take no
  late fee until you turn their reminders on.
* Bills due and sales tax filing dates show on the calendar, with a
  reminder before each.
* Presets is now the Library, with Items: a catalog of the products
  and services you sell, picked on any quote, invoice or job line.
* Tax is set line by line: each line is taxable or not, and a
  document's rate is picked by name.
* Six reports for the CRM, each to print or download: Invoiced by
  Client, Unpaid Invoices by Age, Payments Received, Proposal Win
  Rate, Open Proposals and Job Profitability.
* A deposit invoice's payment is applied to the final invoice with
  Apply Deposit.
* An invoice with nothing paid on it can be cancelled, an invoice or a
  quote can be marked as sent without emailing it, and a quote can be
  marked as declined.
* WordPress's Export and Erase Personal Data tools now reach the
  clients, contacts, and vendors Works holds.
* Every list is one card a row on a phone.
* A saved Stripe key reads "Saved, ends in" its last four characters,
  with Replace and Remove.
* The dashboard leads with what needs you: in Books, taxes and bills
  due and the month end, then what clients owe. Arrange, beside the
  dashboard's title, lets each person drag the panels into an order of
  their own, which is kept for them.
* Lines on quotes, invoices, presets, bills and expenses, and job
  tasks move with a mouse drag; they moved by touch and the keyboard
  only.
* Buttons that stand together are one width and centered, in every
  window and on every page.
* Security fixes throughout, from a review of the whole plugin.

= 2.0.2 =
* The acceptance email's View your signed quote link now opens the
  signed copy for a quote signed in person before it was sent.

= 2.0.1 =
* Tax now reaches every stored total on a site where the Include Tax
  switch was never touched: the quote and invoice documents show the
  tax line, a percent deposit is taken from the taxed total, and the
  client's invoice page matches the editor. A record saved before
  this update recomputes when it is next edited.
* The proposal and invoice previews, the client's proposal page and
  the message editor's preview load their stylesheets in every
  environment, WordPress Playground included.
* The client list prints Individual or Business, the status as a
  label and the dates formatted, and the type reads Individual or
  Business on every screen.
* Quotes, invoices and receipts address a person as First Last.
* An empty list offers Add New, and Create Proposal appears on a new
  client's page as soon as the client is saved.
* Create Job says what it does, a job made from a default-titled
  quote takes its own title, and its due date stays empty unless the
  quote's end date differs from its start.
* The receipt names a payment recorded by hand by its reference note.
* The welcome email, the acceptance confirmation and the receipt,
  which go to the client on their own, are named where they happen,
  on the setup wizard and on the dashboard checklist, each with its
  switch.
* The installer no longer logs a duplicate-key error on a site
  created before August 2026: the message queue's unique key is
  rebuilt under a new name.

= 2.0.0 =
* Works is now a suite of apps, and the CRM is its first app. The
  brand tile in the header opens an app grid; with one app installed
  the grid has one tile, and every page opens where it always did.
* Role names: CRM User, CRM Manager and CRM Admin are now Works User,
  Works Manager and Works Admin. Servicer is unchanged. What each
  role may do does not change.
* Each person's access to an app is set on the Team tab; everyone who
  had access to the CRM keeps it.
* Under the hood the CRM's code moved into its own namespace, and
  stored references to it are rewritten once on update. No table
  changes; your data is untouched.

= 1.1.11 =
* Payment notices from Stripe are checked field by field before a
  payment or refund is recorded.
* Refunds made in the Stripe dashboard are recorded on every Stripe
  API version.
* The Back link on an activity entry only returns to a page of this
  plugin.
* The plugin no longer ships an unused translation template; your
  language comes from WordPress.org's language packs.
* Housekeeping for the WordPress.org review: the security checks are
  written in the form its scanner reads, and the edition guard asks
  WordPress which plugins are active. Nothing changes in use.

= 1.1.10 =
* The setup wizard's environment checks and the dashboard checklist
  say when the server's PHP is missing the October 2026 security
  fixes, with the release to ask your host for. Advisory only; the
  plugin keeps running.
* The Pro page points at the download page for the Pro zip.

= 1.1.9 =
* The setup wizard no longer places your stored Stripe secret key and
  webhook secret in the page; it shows the masked form the Settings
  tabs use. Otherwise keeps this edition's version in step with Pro.

= 1.1.8 =
* Keeps this edition's version in step with Pro; nothing in the free
  edition changes.

= 1.1.7 =
* After each update, the dashboard shows what's new, once for each
  person, until they dismiss it.

= 1.1.6 =
* Groundwork so a later switch to the Pro edition keeps every record
  in place; the Pro page now lists AI app connections.

= 1.1.5 =
* A message sent "now" goes out on the next page load on every
  site; on sites ahead of UTC it could wait for the next scheduled
  run.

= 1.1.4 =
* "Last saved" in a record's header counts from your site's time
  zone, rather than reading hours off right after a save.

= 1.1.3 =
* Going Back to the Calendar from a visit or a log now shows what
  you changed there, instead of the calendar as you left it.
* Unfinished drafts are kept for the full time set in Settings,
  rather than a few hours less depending on your time zone.

= 1.1.2 =
* Calendar items are raised cards with a soft shadow, and an empty
  day lies flat beside them.
* An item booked over another one for the same person shows a grey
  "Overlaps" tag instead of a red outline.

= 1.1.1 =
* A Week view on the Calendar: the seven days side by side on a
  computer, with multi-day projects as bars across the top; on a
  phone, the week as a row of days with the picked day's list below.
* The Calendar sits in a panel like the other screens, its dates are
  in the same type as the rest of the app, and an empty day looks
  like a busy one: the same heading, then a "Nothing scheduled" row.
* The "+" on a day is the gold add button, always at the end of the
  day's heading.
* Rounded buttons and links keep their shape when tapped on a phone,
  and the month no longer leaves the last-tapped day highlighted.
* Clients are named the same way everywhere on the calendar, as the
  client list names them.
* Calendar items are plain cards with a coloured dot for their kind,
  and an empty day's card matches them.

= 1.1.0 =
* A calendar. The dashboard opens on today's schedule, and the new
  Calendar page shows your tasks, projects and meetings by agenda,
  day or month. Tap an item to see it and open its record.
* A personal calendar feed in My Profile adds your schedule to
  Google, Outlook or Apple Calendar. It is off until you turn it on,
  shows titles only unless you include client names and addresses,
  and stops working when you regenerate or turn it off. You can also
  download it once as an .ics file.
* Meetings remember who sent them, and a meeting with no time is an
  all-day event in calendar files. Accepted meetings now stay as
  history instead of being moved to the trash once their day passes.
* Fixed: a task with only a title disappeared from its job.
* Fixed: restoring a trashed record brings back its scheduled
  reminders.
* Fixed: a project that starts on its start date is started, and
  noted in its activity, once instead of twice.
* Fixed: a name with an ampersand, such as "Pat & Lee", showed a
  stray "amp;" after the "&" on the calendar, lists and messages,
  and in the email sender name, and a site title like "Smith & Sons"
  reached the setup wizard's company name the same way. Names now
  show as typed.
* Pale grey hints, captions, labels and counts, and amber warnings,
  are now dark enough to read comfortably (WCAG AA). Gold badge
  text, the outlines of checkboxes, and the edges of text boxes,
  search boxes and dropdowns (on the pages your clients open too)
  are a shade darker for the same reason; other borders, icons and
  placeholders keep their lighter look.
* Invoice, quote and job pages open faster with a large client list.
* The setup wizard, Settings and the invoice page no longer mention
  recurring invoices, which this plugin does not include.
* Fixed: the email you get when a client declines a meeting showed
  the reason's formatting as code. It now shows the reason, and a
  test email shows a decline reason and notes as the real email
  does.
* Fixed: searching jobs, proposals and invoices by a team member's
  name now finds names with &, < or > in them, such as
  "B&B Hauling".
* Fixed: copying a client's address onto a job showed "Done"
  instead of saying so.
* Fixed: on a phone, the file viewer's title and description ran
  past the edge of the screen and hid the edit pencil.
* Links you send clients (invoices, quotes, receipts, files, opt-in
  and unsubscribe pages) now open directly instead of passing
  through a redirect first; links already sent keep working.
* Private files are kept out of the WordPress media library and
  its REST endpoint.
* If an update cannot finish, Settings > System and the setup
  checklist say so, and it is retried a few minutes later.

= 1.0.12 =
* The plugin opens straight onto its setup wizard, inside WordPress's
  own toolbar and admin menu. The terms screen that stood in front of
  it is gone; the Terms and Privacy Policy stay linked under
  Settings > System.
* Fixed: the setup wizard showed without its styles, and offered to
  turn on pretty permalinks when they were already on.
* Skip setup keeps your site title as the company name and names you
  as the owner, so a first quote can go out straight away.
* The Report a Bug button is gone; ask in the support forum instead.
* The sign-in page at /tssg no longer links to The Solo Software
  Group, and the dashboard no longer shows its logo.
* Settings, preset fields, and list filters for recurring invoices,
  services, and service plans no longer appear, since this plugin
  does not include those features.

= 1.0.11 =
* Translations come from WordPress.org language packs, which
  WordPress loads by itself; the plugin no longer loads its own
  translation files.
* Admin requests check their security token with WordPress's own
  nonce check wherever a value is read. Nothing changes in use.

= 1.0.10 =
* Presets fill a new record's terms, tax rate, follow-up, and
  reminder even where the site defaults were already filled in, and
  undo puts those defaults back.
* Saving a record as a preset no longer captures the site's default
  terms or a zero tax rate, so applying it later keeps the record's
  own.
* The apply-preset list shows every preset instead of the first 20.

= 1.0.9 =
* Fixed: a sent quote or proposal could stop accepting a signature
  after its edit page was merely opened or a line's price field was
  tapped, because those saves marked it revised. Saves that change
  nothing no longer revise it.
* A proposal edited after sending now tells the client it is being
  updated, instead of showing the document with nowhere to sign,
  and the change is recorded in its activity.
* Send now refuses a proposal whose expiry date has passed, with a
  note to choose a new one first.
* Fixed: accepting a quote with a deposit due immediately, without
  Stripe connected, showed a bare page; it now links to the deposit
  invoice.

= 1.0.8 =
* Fixed: on a brand-new install, one database link between
  proposals and jobs was skipped. Updating adds it.

= 1.0.7 =
* Every link and form that creates or changes a record now carries
  its own security token: the Add New menu, the pickers' Add New
  links, and the background requests on the client-facing pages.
  A page left open for more than a day asks for a reload instead
  of failing quietly.
* When the Pro edition is activated over this plugin, this plugin
  deactivates itself and leaves a notice; it never touches the
  other one. Every record is kept.
* Scheduled maintenance (reminders, the message queue, the
  external cron endpoint) works within the host's own time limit
  instead of asking for more.
* Exports, reports and attachments are written straight to the
  download; the email previews load their styling from a
  stylesheet.
* Fixed: filtering survey responses by status, score, source or
  question failed with an error; the import clean-up task had
  been matching nothing since the rename; a soft-deleted client's
  verification link still worked; the licence text of one bundled
  component now ships with a .txt extension.

= 1.0.6 =
* The bundled libraries now ship under this plugin's own namespace,
  so another plugin or theme carrying a different version of the
  same library can no longer change which copy this plugin runs.
  Nothing about how the plugin works changed.

= 1.0.5 =
* Renamed to The Solo Software Group Works; the paid edition is
  The Solo Software Group Works Pro. Menus, the setup wizard, the
  sign-in page, and the Plugins screen use the new name. The CRM
  is the first module of Works; nothing about how it works
  changed

= 1.0.4 =
* Changes from the WordPress.org plugin review: every request value
  is sanitized where it is read and every printed value is escaped
  where it is printed, every public form carries a nonce, and the
  client-facing pages load their styles and scripts through
  WordPress
* Reminders, follow-ups, proposal expiry, overdue sequences and late
  fees are part of the free edition
* The free edition carries no locked pages or padlocks; one Pro page
  describes what The Solo Software Group Works Pro adds
* The crop tool for the profile photo and the company logo runs on
  Cropper.js 2.2.0; the bundled Blade and OpenSpout libraries are
  updated
* Requires WordPress 6.4 or newer
* Every request input is unslashed before it is sanitized

= 1.0.3 =
* The plugin header no longer repeats the author's site as the
  Author URI, which the WordPress.org upload check refuses

= 1.0.2 =
* The return from Stripe Checkout no longer trips host firewalls
  that block a parameter named session_id

= 1.0.1 =
* Card payments are recorded the moment the client returns from
  Stripe, with or without a webhook

= 1.0.0 =
* First release on WordPress.org
* Presets and custom proposals are included
* The Solo Software Group Works Pro replaces this plugin on activation and keeps every
  record; one Pro page in the menu describes what it adds
* Typefaces are bundled with the plugin instead of loaded from a
  font service
* Settings > System has a Data section with an opt-in delete on
  uninstall

= 0.1.13 =
* The About panel's Check for updates button no longer changes
  size while it works, and the maker link sits on its own row,
  pointing at the plain-language page about the plugin

= 0.1.12 =
* Settings > System has an About panel showing the version you are
  running, a link to The Solo Software Group, and an Update button
  when a newer version is available
* Check for updates from that panel instead of waiting for the next
  scheduled check

= 0.1.11 =
* The dashboard shows only the modules your role can open
* An unverified email address no longer hides a client's email
  notifiers or drops them from a bulk send; both warn instead
* Converting a proposal to an invoice no longer copies the
  proposal's personal note through its preset
* The toolbar's WordPress menu handle is drawn from the standard
  WordPress icon font rather than a bundled copy of the logo

= 0.1.10 =
* Meetings can be cancelled
* The update runner clears compiled templates again
* Scheduled jobs start on their start date again
* The setup check reports the real PHP floor, 8.3

= 0.1.9 =
* Schema version bumped so new tables install on update, not only
  on a fresh activation

= 0.1.8 =
* Proposal type conversion between quote and contract
* Notification templates no longer send with nothing to report

= 0.1.7 =
* Tested against WordPress 7.1

= 0.1.6 =
* Plugin icon on the updates screen and in the version details
  modal

= 0.1.5 =
* Requires PHP 8.3, matching the dependency tree the plugin has
  always shipped

= 0.1.3 =
* Security pass: merge tag escaping, sandboxed log previews,
  export tokens gated at mint, import ownership checks, and one
  source for visitor IP
* Branded sign-in at /tssg, carrying the site's own identity
* Header navigation, account menu, and list pills reworked
* WordPress account details stay off client-facing documents and
  invites
* Invoices: a corrected refundable ceiling and a past due filter

= 0.1.2 =
* Append-only consent ledger
* Third-party service disclosure
