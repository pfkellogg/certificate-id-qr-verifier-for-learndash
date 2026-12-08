=== AIKellogg Certificate ID & QR Verifier for LearnDash ===
Contributors: pfkellogg
Tags: learndash, certificate, qr code, verification, lms
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Puts a unique ID and a scannable QR code on LearnDash certificates. Anyone can scan it to see that the certificate is genuine.

== Description ==

A certificate is only worth something if people can trust it. This plugin adds two things to LearnDash certificates:

* **A QR code**, added to every certificate automatically. Scan it with any phone camera and it opens a public page on your site that says **Certificate Verified**, with the learner's name, the course (or quiz, or group), and when it was completed.
* **A unique certificate ID**, such as `FSB-1795464733-6-1`, shown on the verification page. To print it on the certificate too, add the `[cp_ld_certificate_id]` shortcode to your certificate template (see "Where things go" below), so the two can be compared.

It needs LearnDash. Without it the plugin does nothing and says so on the Plugins screen.

Every feature, in a 5-minute video:

https://www.youtube.com/watch?v=oKOLbVaC-Ps

The link in the QR code is signed with your site's secret keys, so it can't be forged: change one character, or point it at another learner, and the page says "Certificate could not be verified". If the learner's course data is deleted, the certificate no longer verifies. Nothing extra is stored in the database.

The QR code is made by the plugin itself, on your server. It doesn't use an outside QR service.

= Where things go =

With no setup, every certificate gets the QR code in the bottom-right corner, labelled "Scan to verify". The ID is printed only where you put its shortcode.

To move the QR code, open the certificate (LearnDash LMS → Certificates) and use the **Certificate layout** box: drag the QR code (and the learner photo, when photos are on) on a picture of the page, or click **Landscape** or **Portrait** to start from the included navy-and-gold background, which sets the page direction, the featured image and the positions in one go.

To print the ID, or to set the positions in the template instead, put these shortcodes in your LearnDash certificate (positions are in millimetres from the top-left corner of the page):

* `[cp_ld_certificate qr_x="240" qr_y="155" qr_size="36" show_url="1"]` — where the QR code goes, its size, and (with `show_url="1"`) the verification link printed under it.
* `[cp_ld_certificate_id prefix="FSB" size="5"]` — the certificate ID, with your own prefix (CERT if you leave it out). The verification page shows the same ID.

= Approval numbers by date (state boards, CE credits) =

Courses approved by a state board or an accrediting body often get a new approval number every year. A certificate must show the number that was valid when the learner completed it, so learners who finished last year keep last year's number.

On each course (or quiz, or group) fill in **Approval numbers by date**, on its **Settings** tab: one row per period, with From, To and the number. Then put `[cp_ld_approval_number before="Approval #: "]` in the certificate. The verification page shows the number as well. When a new number arrives, add a row. Certificates already issued keep theirs. If no period covers the completion date, nothing is printed (or `default="..."`).

= CEUs and other course fields =

`[cp_ld_postmeta key="ceu" before="CEUs: "]` prints a field of the certificate's course, quiz or group: CEUs, credit hours, an instructor, anything. Make the field with **Advanced Custom Fields** (its choice labels and lists print as ACF formats them) or use a plain custom field. `after="..."` adds text after the value, `empty="..."` is printed when there is none (a value of 0 counts as a value), and `post_id="123"` reads another post.

The older shortcodes for this, `[pfk_postmeta]`, `[elc_postmeta]`, `[elc_certificate_course_postmeta]` (eLearning Complete) and `[dvp_postmeta]` (SlashDash), keep working with their own attributes when their plugins are switched off.

= Expiration dates =

`[cp_ld_certificate_expires years="1"]` (or `days="365"`, and `format="d-m-Y"`) prints when the certificate expires, counted from the completion date.

= Valid, expired or not active: a low-maintenance status =

`[cp_ld_certificate_status start="..." end="..."]` in a certificate prints one of three texts, depending on when the learner completed:

* completed before `start`: **Expired** (or your text in `expired="..."`)
* from `start` up to (not including) `end`: **Valid** (or `valid="..."`)
* at `end` or later: **Not active** (or `not_active="..."`)

Once `end` has passed, a certificate completed in the period says **Expired** when it's viewed, and its verification page says **Certificate Expired** ("A genuine certificate, valid until ..."). While the period runs, the verification page says **Certificate Verified** with "Valid until ...". The verification page takes the dates from this shortcode in the course's certificate template, so you only change them in one place.

`start` and `end` take a Unix timestamp (`1767225600`) or a date and time (`2026-12-31 23:59:59`), read in your site's time zone (Settings → General). When a period ends, only the two dates change. Leave out `end` for "no end yet". Add `step="123"` to use the completion of lesson or topic 123 instead of the course's.

Example: `[cp_ld_certificate_status start="2026-01-01" end="2027-01-01" expired="Expired" valid="Valid through Dec 31, 2026" not_active="Not yet active"]`

= A verification page with a search box =

Put `[cp_ld_certificate_search]` on a page: visitors type a certificate ID and go to its verification page.

= Replacing eLearning Complete's Certificate Tracker and Certificate Verifier =

This plugin replaces the older pair **Certificate Tracker for LearnDash** and **Certificate Verifier for LearnDash** (eLearning Complete). Switch them off and everything they made keeps working:

* Every certificate ID they issued still verifies. It is read from the learner's saved record (the `elc_certificate_ids` user meta), with its original completion date, even if the course was reset and taken again later.
* `[elc_certificate_id prefix="..."]` in your certificate templates prints the same IDs as before.
* QR codes printed with `[su_qrcode]` (Shortcodes Ultimate) still carry the certificate ID, and the old codes on certificates already issued still work: your page with `[elc_ssc_front_search]` becomes the search box and sends them to the verification page.
* Where a template has that old QR code, this plugin doesn't add a second one.

The saved record is never deleted, not even when this plugin is deleted.

= Free certificate backgrounds =

Two certificate backgrounds come with the plugin, landscape and portrait (US Letter, navy and gold, with a seal). One click in the Certificate layout box adds one to the Media Library and makes it the certificate's featured image.

= Optional: a learner photo =

Under **Settings → Certificate Verifier** you can also require a photo of the learner: certificates then show it, the verification page shows it too, and learners without a photo are asked to upload one (with the **Certificate Photo Upload** block) before they can download a certificate. The photo is frozen on each certificate when it's first issued: if the learner changes their profile photo later, the certificate, its saved copy and the verification page keep the original. That snapshot is the one source of truth, so nobody can put their own face on someone else's account and pass the certificate off as theirs. Photo changes are logged. It's off unless you switch it on.

= Optional: keep a copy of every certificate =

Switch on **Settings → Certificate Verifier → Certificate store** and every certificate your learners earn is kept on your site, as the PDF LearnDash made (QR code, ID and all) and a picture of it:

* **Saved the moment it's earned** (a course or group completed, a quiz passed), or the first time it's opened.
* **Emailed** if you like: one email to the learner with the certificate attached, and copies to their group leaders, the site admin, or any address you add. **Send me a test email** shows you what it looks like.
* **LearnDash LMS → Certificate Store** lists them all: search by name, email, course or certificate ID, filter by course and date, sort, view, download the PDF, email it again, or download a CSV.
* **A My Certificates page for learners**, made with one click (or the **My Certificates** block, or `[cp_ld_my_certificates]`): each learner sees their certificates, downloads them, and can **share** one. A shared certificate's picture shows on its verification page, the same page its QR code opens, so an employer sees the certificate itself. Group leaders also get a **My learners** tab.
* **Private by default.** Files are stored in `uploads/aikellogg-certificates/` under names nobody can guess, and are sent only to the learner, administrators and (if you allow it) the learner's group leaders. Only the picture of a certificate its learner shared is public.

Pictures are made on your server when PHP's Imagick can read PDFs; on servers where it can't, your browser makes them the next time you open the Certificate Store (with pdf.js, included). If you used **Certificate Library for LearnDash**, the store stays off while it's active, and brings its certificates in with one click; its links keep working.

The store adds one database table, and is removed with the plugin only if you choose that (Advanced).

= Privacy =

The verification page is public, by design: anyone who sees a certificate can scan it. It shows the learner's name, the course and completion details, and (if photos are switched on) their photo. It does not show their email address. Mention certificate verification in your site's privacy policy.

With the certificate store on, the site keeps a copy of each certificate a learner earns. It works with WordPress's **Export Personal Data** and **Erase Personal Data** tools, removes a learner's certificates when the learner is deleted, and suggests text for your privacy policy.

= External services =

The plugin contacts no outside service unless you switch on both the learner photo and **Use a learner's Gravatar as their photo** (Settings → Certificate Verifier; both are off by default). Then, for a learner who hasn't uploaded a photo, it sends a hash (MD5) of the learner's email address to Gravatar (gravatar.com, a service by Automattic) to see whether they have a picture, and shows that picture on their certificate and verification page. Gravatar's terms: https://wordpress.com/tos/ and privacy policy: https://automattic.com/privacy/

The QR code is made on your server: no outside QR service is used.

= Included library =

The certificate store includes **pdf.js** 6.5.438 by Mozilla (Apache License 2.0, `assets/vendor/pdfjs/LICENSE`), used only in an administrator's browser to make certificate pictures on servers that can't. Its source: https://github.com/mozilla/pdf.js (the files are its official build: https://github.com/mozilla/pdf.js/releases/tag/v6.5.438).

LearnDash is a trademark of its owner. This plugin is independent: it is not made or endorsed by LearnDash, nor by eLearning Complete.

== Installation ==

1. Install and activate **LearnDash**, and set up a certificate for a course, quiz or group.
2. Install **AIKellogg Certificate ID & QR Verifier for LearnDash** from **Plugins → Add New**, or upload the zip, and activate it.
3. That's all: certificates now carry a QR code. Add `[cp_ld_certificate_id]` to your certificate template to print the ID, and optionally `[cp_ld_certificate]` to place the QR code.

== Frequently Asked Questions ==

= Does it work with LearnDash's Certificate Builder add-on? =

It works with LearnDash's built-in certificates (the PDF certificates you edit as a certificate post). Support for the Certificate Builder add-on is planned.

= What does the verification page show? =

The site name, the learner's name, the certificate ID, "Certificate Verified", the course (or quiz or group) and when it was completed. With photos on, the learner's photo too.

= Are the approval numbers removed when the plugin is deleted? =

No. They belong to your courses, and they're the record of what each certificate was approved under. They stay in case you reinstall.

= Can someone fake a verification link? =

No: the link carries a signature made with your site's secret keys. Any change to it fails verification.

= Can learners see other learners' certificates? =

No. Only administrators, and group leaders for their own groups' learners, can look at another learner's certificate.

= I used eLearning Complete's Certificate Tracker and Verifier =

Deactivate them and keep your templates and verification page as they are: see "Replacing eLearning Complete's Certificate Tracker and Certificate Verifier" above.

= I use the FastDash / SlashDash Toolkit's Certificate Verifier module =

Use one or the other: with both active, certificates would get two QR codes. The plugin warns you on the Plugins screen.

= Where are saved certificates kept, and who can open them? =
In `wp-content/uploads/aikellogg-certificates/`, never in the plugin's folder (updates don't touch them). Every link goes through WordPress, which sends a certificate only to its learner, administrators and, if you allow it, the learner's group leaders. On Apache and LiteSpeed the folder refuses direct requests; on any server the file names carry a random part nobody can guess.

= Certificates were earned before I switched the store on =
They're saved the first time they're opened. On the My Certificates page, a learner sees them with an **Open certificate** button: opening it saves it.

= Saving at the moment it's earned doesn't work on my host =
It needs your site to be able to reach itself (Tools → Site Health, "loopback request"). Without that, the email still goes out, with a link to the certificate, and it's saved the first time it's opened.

== Screenshots ==

1. A landscape certificate with its ID, approval number, status and QR code (the sample background from the plugin's GitHub page).
2. The verification page after scanning: Certificate Verified, valid until the end of its period.
3. The same certificate after its period ended: Certificate Expired, and still marked as genuine.
4. A forged or changed link: Certificate could not be verified.
5. The search box, [cp_ld_certificate_search]: type an ID to check it.
6. Approval numbers by date, on the course edit screen.

== Changelog ==

= 1.4.0 =
* New: the Certificate layout box on each certificate's edit screen. Drag the QR code and the learner photo into place on a picture of the page (or type the millimetres, or use the arrow keys), and print the link under the code if you like. Numbers in the template's [cp_ld_certificate] shortcode still win, so nothing moves on certificates you already have.
* New: Landscape and Portrait starting points with the included navy-and-gold backgrounds: one click sets the page direction, the featured image and where the QR code and photo go.
* New: the smart postmeta shortcode. [cp_ld_postmeta key="ceu" before="CEUs: "] prints a course's, quiz's or group's own field on its certificate (CEUs, credit hours, an instructor), from Advanced Custom Fields or plain custom fields. The older [pfk_postmeta], [elc_postmeta], [elc_certificate_course_postmeta] and [dvp_postmeta] shortcodes keep working when their own plugins are switched off.
* Fixed: the Approval numbers by date box was hidden by LearnDash's tabbed edit screen. It now shows on the Settings tab of courses, quizzes and groups.

= 1.3.0 =
* New, optional: the certificate store. Keep a copy of every certificate (PDF and picture), saved when it's earned or first opened; email it to the learner with copies to group leaders, the admin or other addresses; find, view, email and export them under LearnDash LMS → Certificate Store; a My Certificates page and block for learners, who can share a certificate on its verification page; group leaders see their learners'. Off until you switch it on.
* Settings → Certificate Verifier now has two tabs: Photo & QR, and Certificate store.
* Brings in certificates saved by Certificate Library for LearnDash, and keeps its links working.
* Requires WordPress 6.2.

= 1.2.2 =
* Gravatar is used only when you switch it on (new setting, off by default); until then the plugin never contacts gravatar.com.
* Scripts and styles load as files, only on the screens that use them.
* Checks that LearnDash is active before using it, and says so on the Plugins screen when it isn't.
* Clearer description: the QR code is automatic, the printed ID comes from a shortcode.

= 1.2.1 =
* New name for the WordPress.org directory: AIKellogg Certificate ID & QR Verifier for LearnDash (text domain aikellogg-certificate-id-qr-verifier-for-learndash). Nothing else changes: your settings, certificate IDs and photos stay as they are.

= 1.2.0 =
* New name for the WordPress.org directory: Certificate ID & QR Verifier for LearnDash (was Certificate Photo Verifier For LearnDash).
* Fixed: the QR codes could not be scanned (several errors in the code generator). Every link length now scans.
* The certificate ID is the same on the certificate and on the verification page, with your prefix.
* The learner photo is optional, and off by default; no Gravatar is loaded while it's off.
* The verification page no longer shows the learner's email address.
* Only administrators and group leaders can view another learner's certificate.
* The verification link under the QR code fits on the page.
* All text can be translated; settings are removed when the plugin is deleted.
* Replaces eLearning Complete's Certificate Tracker and Certificate Verifier for LearnDash: their saved IDs, shortcodes and QR codes keep working.
* New: `[cp_ld_certificate_search]`, a search box for certificate IDs.
* New: approval numbers by date on courses, quizzes and groups, with `[cp_ld_approval_number]`, also shown on the verification page.
* New: `[cp_ld_certificate_expires]`.
* New: `[cp_ld_certificate_status start end]`: Expired, Valid or Not active (or your own texts), from the completion time of the course, quiz, group, lesson or topic.

= 1.1.0 =
* Certificate ID on the verification page; show_url option.

= 1.0.0 =
* First version.

== Upgrade Notice ==

= 1.2.2 =
Gravatar is now off unless you switch it on in Settings → Certificate Verifier. Turn it on there if your learners' Gravatars were used as their certificate photos.

= 1.2.1 =
A new name for the WordPress.org directory; nothing else changes.

= 1.2.0 =
Fixes QR codes that could not be scanned. The learner photo is now optional (off by default).
