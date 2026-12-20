# Website administration

## Sign in

1. Open [the local administration panel](http://127.0.0.1:8000/admin) (guests are redirected to `/admin/login`).
2. Enter the website administrator email and password from your password manager. Use the eye button inside the password field if you need to reveal or hide your password, and check **Remember me** only on a trusted device.
3. Select **Sign in** (or press **Enter**). On narrow screens, open the menu to see the sections.
4. Select **Log out** in the sidebar when you finish.

Use **Back to website** on the sign-in screen (or **View website** inside the dashboard) to open the public site. There is no public registration page.

## Dashboard overview

The [Dashboard](http://127.0.0.1:8000/admin) summarizes live catalog and
inquiry activity directly from MariaDB:

- **Summary cards:** Total products (published vs. draft), total categories
  (active vs. inactive), total inquiries (quote requests vs. general), and
  new inquiries awaiting review alongside Under Review, Responded and Closed
  counts.
- **Inquiry distributions:** Status breakdown (`New`, `Under Review`,
  `Responded`, `Closed`) and inquiry type breakdown (`Quote Request` vs.
  `General Inquiry`) with counts and percentage shares.
- **Recent activity:** Latest five recently received inquiries, recently
  updated inquiries, recently added products and recently updated products,
  each linking directly to its detail or edit page.
- **Website sections:** Quick links to Products, Categories, Inquiries,
  Settings, Administrators and My Profile.

## Manage products

Open [Products](http://127.0.0.1:8000/admin/products) from the sidebar or
dashboard. Search by product name or internal SKU. Use **Filters** on the
right side of the toolbar to narrow by category and status. Select a column
heading to sort by product name, category, price, display order or creation
date. The **Sizes** column displays each product's saved dimensions as
compact badges with an in-place **+N more** toggle when more than two sizes
exist. The **Price** column displays the configured business currency symbol
once a currency is set under **Settings**. The list offers 10, 25 or 50
rows per page.

### Create one or multiple products

1. Select **Create product**. A single blank product card opens by default.
2. Enter the **Product name** and choose an active **Category**. If no
   categories appear, create or activate one under **Categories** first.
3. Enter an optional **Price** with up to two decimal places. The label and
   prefix show the configured currency from **Settings** (or **Currency
   unset** until confirmed by the business). Leaving the price blank saves
   no price; entering `0.00` saves zero.
4. Under **Available Sizes**, select **Add another size** to enter one or
   more `Width × Length` dimensions in inches (`in`) or centimeters (`cm`).
   Remove any entry with its trash button. Duplicate equivalent sizes on
   the same product are prevented automatically.
5. Add optional short and full descriptions, publication settings
   (**Draft** or **Published**, display order, **Featured product**), and
   any confirmed **Specifications**.
6. Under **Product images**, upload an optional **Cover Image** (left
   panel) for catalog listings and optional **Additional Images** (right
   panel) for the gallery.
7. To add more products in the same submission, select **+ Add another
   product** at the bottom right. Previously filled cards collapse
   automatically to keep scrolling short, and any card can be reopened or
   removed before submission (dirty cards ask for confirmation).
8. Select **Create** (or **Create N products**). All products are validated
   and saved atomically; if any product has errors, affected cards expand
   automatically and no partial records or stray images are saved.

### Edit an existing product

Open a product by name or choose **Edit** in the Products table. Edit
details, price, **Available Sizes**, **Specifications**, **Cover Image**,
or **Saved Additional Images**, then choose **Save changes**. Renaming
keeps the original URL slug, and any existing internal SKU stays preserved
automatically.

### Specifications

Choose **Add specification** for each confirmed detail. Supply both a
label and a value, including units where appropriate. Use a label only
once per product. Edit either field directly, use the arrows to change
the order, or select the trash icon on a row to remove it. Save the product.

### Photos (Cover Image and Additional Images)

- **Cover Image (left panel):** Accepts one main product photo (JPEG, PNG
  or WebP up to 2 MiB and 6,000 pixels per side) plus an optional alt-text
  description. This image is used for product thumbnails and main catalog
  displays. If left empty, the first additional image acts as the listing
  thumbnail fallback (or **No photo** if no images exist).
- **Additional Images (right panel):** Accepts multiple supporting gallery
  photos. Reorder, describe, replace or remove additional images without
  changing your selected **Cover Image**. On **Edit**, select the star
  button (**Set as cover**) on any saved additional photo to promote it to
  Cover Image. Anyone with a saved file URL can view it, including draft
  product photos.

### Retire, delete or bulk-delete products

Set **Status** to **Draft** and save to hide a product without losing its
details. Products linked to customer inquiries cannot be selected or
deleted (both their checkbox and **Delete** action are hidden).

- **Delete a single product:** Select **Delete** beside **Edit** in the
  Products table (or **Delete** in the Edit Product header), review the
  product name in **Delete product?**, and confirm **Delete product**.
- **Bulk delete selected products:** Check individual product checkboxes
  (or use the header **Select All** checkbox to select all eligible rows on
  the current page). The toolbar **Delete selected (N)** button beside
  **Filters** activates automatically. Select it to review the list of
  selected products and thumbnails in **Delete N products?**, then confirm.
  Selections clear automatically when search, filters, sorting or pages
  change, and deletion is all-or-nothing if any selected product changes or
  becomes linked to an inquiry before confirmation. Deletion permanently
  removes the product, its sizes, specifications and photos while keeping
  its category intact.

## Manage categories

Choose **Categories** in the sidebar or on the dashboard, or open
[the local category list](http://127.0.0.1:8000/admin/categories).
Search by name and use the filter beside Search to show active or inactive
categories. Clear both controls to see everything. Select **Category name**
or **Display order** to sort and select it again to reverse the order.
The list starts with 10 rows per page. On a phone, swipe across the table
to see the remaining columns, or tap a category name to open it.

### Create one or multiple categories

1. Select **Create category** and enter a unique name of up to 150 characters.
   Changing capitalization alone does not make a new name.
2. Optionally add a description of up to 15,000 characters.
3. Set **Display order** to a whole number from 0 to 4,294,967,295. Smaller
   numbers come first. Leave it at 0 if the order does not matter.
4. Leave **Active** on for categories available for new listings. Turn it
   off to keep a category for later.
5. To create more categories in the same submission, click anywhere inside
   the dashed **Add another category** card underneath the last category
   form (or select **+ Add category** in the upper right). Each new card is
   independent, preserves your existing entries, and updates the submit
   button count (**Create 2 categories**, **Create 3 categories**, etc.).
6. Select **Create category** (or **Create N categories**) to save all
   categories together in a single transaction.

The small text below the name is the slug, the part of a future web address
that identifies this category. It is created automatically. Similar names
can produce the same slug, so the system adds a number such as `-2` when
needed. Creating a category does not publish a public page.

### Edit or change availability

Open the category by name or choose **Edit**, change the details, then
select **Save changes**. Renaming keeps the saved slug so links stay stable.
Turn **Active** off and save to exclude the category from new listings.
Its products stay linked. Turn it on again and save to restore availability.

### Delete an unused category

Check the **Products** count first. If it is zero, open the category, select
**Delete**, review the name and confirm only if you want to permanently
remove it. Choose **Cancel** to keep it.

Every product needs a category, including drafts. While any product is
linked, the edit page explains why deletion is blocked. Deactivate the
category to keep those links, or reassign each product in **Products**.
If a product was added while you had the page open, reload the list
to see the current count.

## Manage inquiries

Open [Inquiries](http://127.0.0.1:8000/admin/inquiries) from the sidebar or
dashboard. When unread inquiries with status **New** exist, the sidebar shows
a count badge beside **Inquiries** and the list heading summarizes how many
await review.

Search by reference number, customer name, email address or company name.
Use the filter beside Search to narrow by **Inquiry type** (`General Inquiry`
or `Quote Request`) and **Status** (`New`, `Under Review`, `Responded` or
`Closed`). Select column headings to sort by reference, customer, type,
status or submission date. You can also toggle the **Company** and **Last
updated** columns from the column menu. The list displays 10, 25 or 50 rows
per page, with newest submissions first by default.

### Review inquiry details and quote requests

Select an inquiry row or choose **View** to open its detail page. Customer
details are read-only so submitted requests are not altered accidentally.
The detail view displays:

- **Inquiry overview:** unique ULID reference (copyable), current status,
  inquiry type, submission date, last updated date and requested product count.
- **Customer contact:** customer name, optional company name, email address
  (clickable `mailto:` link and copyable) and optional phone number.
- **Message:** the customer's full message.
- **Requested products** (shown for quote requests): each requested product
  with a link to its catalog entry, SKU, requested quantity (or **Not
  specified**), unit and per-product notes. No prices or binding quote offers
  are generated automatically.

### Update status and track responses

Use the header actions on the detail page to track review progress:

1. Choose **Update status** to switch between **New**, **Under Review**,
   **Responded** and **Closed**.
2. Choose **Mark as Responded** when you have replied to the customer. You
   may optionally enter a private internal note in the same dialog (for
   example, the date and summary of the email or phone call). The inquiry
   status changes to **Responded**, the **Last updated** timestamp updates,
   and any optional note is recorded immediately.

Automated outgoing customer emails are not configured. Reply to customers
using your email client or phone, then update the status in the dashboard.

### Private internal notes

The **Internal notes** section at the bottom of each inquiry lists private
administrator notes in chronological order (oldest first) with the original
author's name and timestamps. Internal notes are strictly restricted to
authenticated administrators and never appear on public pages.

- Select **Add internal note** to record follow-up details or review notes.
  Your administrator account is recorded as the author automatically.
- Select **Edit** on a note to revise its text. Editing preserves the
  original author and marks when the note was edited.
- Select **Delete** on a note and confirm to permanently remove that note.

### Close or delete an inquiry

To keep an inquiry for future reference after handling it, set its status
to **Closed** instead of deleting it.

Reserve **Delete** for spam or confirmed permanent removal. Selecting
**Delete** opens a confirmation dialog that states the customer's name and
the exact number of requested product lines and internal notes that will
also be permanently deleted. Deleting an inquiry never deletes catalog
products or administrator accounts. If another administrator updates the
inquiry or adds a note while your confirmation dialog is open, deletion is
blocked until you reload and review the latest details.

## Manage website settings

Open [Settings](http://127.0.0.1:8000/admin/settings) from the sidebar or
dashboard to maintain public company details used across the upcoming public
website:

- **Company identity:** Company name, optional **Product price currency**
  (`USD`, `PHP`, `CAD`, `EUR`, `GBP` or `AUD` — leave unset until confirmed
  by the business; never converts existing stored prices), short company
  description, optional website logo (JPEG, PNG or WebP up to 2 MiB and
  6,000 pixels per side) and accessible logo alt text.
- **Contact information:** Company email address, contact phone number,
  business hours and business address.
- **Social media links:** Optional Facebook, Instagram and LinkedIn profile
  URLs (must start with `http://` or `https://`).

Leave any unconfirmed field blank until finalized by the business. Never
enter SMTP passwords, API tokens or database credentials here. Clear the
logo preview and select **Save settings** to remove a previously uploaded
logo. If settings were updated in another session while you had the page
open, reload before saving again.

## Manage administrator accounts

Open [Administrators](http://127.0.0.1:8000/admin/administrators) to view
signed-in administrator accounts and add additional staff accounts without
sharing a single password. Public registration remains disabled.

- **Add administrator:** Select **Add administrator**, provide a name,
  unused email address and a strong password (16 to 72 bytes with uppercase
  letters, lowercase letters and numbers), then enter **your current
  password** to authorize creating the account.
- **Remove a secondary administrator:** Select **Delete** beside an
  eligible account and confirm with your current password. To prevent
  accidental lockout or loss of note authorship history, you cannot remove
  your own active account, the original administrator account, the last
  remaining administrator, or any administrator who has authored inquiry
  notes.

## Manage your profile and password

Open [My Profile](http://127.0.0.1:8000/admin/profile) to view your account
overview and maintain your own sign-in credentials:

- **Profile details:** Update your display name at any time. Changing your
  sign-in email address requires confirming your current password and using
  an email address not already registered to another account.
- **Change password:** Enter your current password and a new strong
  password twice (16 to 72 bytes, uppercase, lowercase and numbers,
  different from your current password and separate from database or app
  secrets). Your current browser session remains signed in while older
  sessions are invalidated.

## First administrator on a new installation

The initial local administrator already exists. The following instructions
are for a new installation with its own database and no administrator.
Open PowerShell in the project root. Check the environment and database
before applying any pending migrations.

```powershell
$php = 'C:\tools\php84\php.exe'
& $php artisan migrate:status
& $php artisan app:create-admin
```

The first command reads migration status. The second writes one user record
and refuses to run once an administrator exists. It requests a name, an unused
email and a password twice. Use a unique password generated in your password
manager. The password is hidden as you type. It must be at least 16 characters
and at most 72 bytes. Keep it separate from the database account and never
send it through chat or put it in a shell command.

Only users explicitly marked as administrators can enter this panel.
Filament's generic user creation command does not assign this permission.
If you lose access, contact the project maintainer. No email recovery service
has been configured.
