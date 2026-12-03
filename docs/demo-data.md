# Demo data: Adunni Hair & Beauty Studio

A fictional Lagos salon you can load on a development or staging copy to try every phase yourself. It is never loaded in production; the command refuses.

## Load it

```bash
cd backend
php artisan app:demo            # add or refresh demo data
php artisan app:demo --fresh    # WIPE the database first, then load (asks to confirm)
php artisan app:demo --fresh --vat   # the same, with VAT at 7.5% switched on before the history is billed
php artisan app:demo:calc       # print worked invoices and staff credit, no database needed
```

## Sign in

**Password for every account:** `Adunni@2026`

Sign in with the **email or the phone number**. Phone numbers can be typed the local way (`0803 000 1234`) or with `+234`. Each person lands in the area their role allows.

| Name | Email | Phone | Role | Lands on |
|---|---|---|---|---|
| Adunni Bakare | adunni@adunni.test | 0902 000 0774 | Owner | Admin |
| Ngozi Okafor | ngozi@adunni.test | 0811 000 3336 | Supervisor (also braids and wigs) | Admin |
| Kemi Adeyemi | kemi@adunni.test | 0806 000 1917 | Front desk / Cashier | Front desk |
| Emeka Nwosu | emeka@adunni.test | 0708 000 1060 | Front desk / Cashier | Front desk |
| Chiamaka Eze | chiamaka@adunni.test | 0807 000 5779 | Employee: braider, wigs | Staff |
| Funmilayo Ogunleye | funmilayo@adunni.test | 0814 000 6133 | Employee: braider, hair care | Staff |
| Blessing Udoh | blessing@adunni.test | 0708 000 5564 | Employee: braider | Staff |
| Hauwa Abdullahi | hauwa@adunni.test | 0817 000 0998 | Employee: braider, hair care | Staff |
| Zainab Musa | zainab@adunni.test | 0809 000 0923 | Employee: nail technician | Staff |
| Efe Omoregie | efe@adunni.test | 0908 000 4249 | Employee: nail technician (pedicures) | Staff |
| Tolani Johnson | tolani@adunni.test | 0807 000 4176 | Employee: lashes and makeup | Staff |
| Precious Okon | precious@adunni.test | 0808 000 8751 | Employee: apprentice | Staff |

The phone numbers are the same on every machine. The two cashiers have no employee profile, because they do not do salon work; everyone else can be credited for services.

### Things to try in Phase 1

1. Sign in as **Chiamaka** and open `/admin/settings/`: you are told you have no access, and the attempt is recorded.
2. Sign in as **Adunni**, open **Staff**, add a cashier with only a phone number, then sign in as them: they must choose a new password first.
3. As Adunni, open **Settings > Tax**, switch VAT on at 7.5%, and see the change in the history. Switch it off again the same way.
4. Type a wrong password for **Kemi** five times: sign-in is locked for 15 minutes on that device.
5. Leave **Kemi** signed in and idle for 30 minutes: the next click asks her to sign in again. Employees stay signed in for 7 days.

### Things to try in Phase 2

1. Sign in as **Adunni** and open **Catalogue**. Services are grouped by category; Knotless braids shows "3 variants from ₦30,000".
2. Open **Knotless braids**, change the Medium price, save, and see the change in the history at the bottom. Change the credit split to 70% and read the worked example for 1, 2 and 3 staff.
3. Add a new service with variants, then add the variants and their prices.
4. Sign in as **Kemi**, open **Customers**, and add a customer using the phone number of someone already in the list (any way of writing it). You are warned and shown the existing customer; **Add anyway** saves.
5. Search customers by name, by a full number, or by its last 4 digits.
6. Sign in as **Adunni**, open **Customers**, open anyone, and use **Remove personal data** (type REMOVE). The name becomes "Removed customer". Kemi and Ngozi do not see this button, and the API refuses them.
7. Sign in as **Chiamaka**: the Catalogue and Customers pages are refused, and the services list the API gives her has no prices.

### Things to try in Phase 3

Use a laptop for the desk and phones (or narrow browser windows, one per person) for staff. Each person signs in on their own device.

1. Sign in as **Kemi** (desk). The **Visits board** shows this morning's visits: Funke's knotless braids done by three braiders, a pedicure still waiting for Zainab, a frontal install with an extra wash waiting for approval, lashes that Precious disputed, and a walk-in for cornrows.
2. Open **New visit**: pick a customer or type a guest name, add "Knotless braids, Medium" and three packs of X-pression hair, assign Chiamaka, and open it. The reference looks like V-261127-006.
3. On a phone, sign in as **Chiamaka**. The new visit is at the top, marked "For you". Open it, tap the service, tap **I did this**. That is three taps.
4. On another phone, sign in as **Funmilayo**, open the same visit and tap **I did this**: she is told it is already recorded and offered **Join**. After she joins, the credit shows Chiamaka 60%, Funmilayo 40% (the service's split).
5. As **Hauwa**, open Tope's visit and use **Ask for an extra service**. Sign in as **Ngozi** (supervisor) and open **Approvals**: approve or reject it. Hauwa sees the decision under the bell.
6. As **Ngozi**, open Ladi's lashes visit from the board: Precious disputed it. Dismiss the dispute, or **Correct** it to Tolani alone. The original stays visible as "Replaced".
7. As **Kemi**, try to remove a service that has been recorded: there is no button, and the API refuses her. Ngozi can remove it with a reason, which cancels the record too.
8. As **Chiamaka**, open **My work** to see what she is credited on and her share. No prices anywhere on the staff screens.

The script for a live rehearsal with real staff is in [staff-walkthrough.md](staff-walkthrough.md).

### Things to try in Phase 4

The demo now has about 90 days of billed visits behind today's open ones (around 1,500 bills; building them takes about 2 minutes). The desk's step-by-step guide is in [desk-billing-guide.md](desk-billing-guide.md).

1. Sign in as **Kemi** and open Funke's knotless braids from the board. Under the items, the **Bill** shows each line, the total and "Paid so far" (₦0 until payments arrive in Phase 5).
2. Open the nails visit: the pedicure nobody recorded is marked **Stops the bill**, and **Finalise bill** is greyed out. Kemi cannot get past it.
3. Sign in as **Ngozi** and open the same visit: **Finalise with exception** asks for a reason. The invoice is issued and the exception is listed for the owner.
4. As **Kemi**, on Funke's visit, use **Discount on the bill**: 5% applies at once. Try 20%: it is above her limit (10%, and at most ₦5,000 per bill), so it shows **Waiting for approval** and the total does not change. As **Ngozi**, open **Approvals** and approve it; the total drops.
5. Finalise a bill and open the invoice: number (for example INV-2026-01496), lines, discounts and total. **PDF to print** opens the A4 invoice.
6. As **Adunni**, switch VAT on in **Settings > Tax** at 7.5%, open a visit and see the VAT line on the draft bill. Invoices already issued keep the tax they were billed with. Switch it off again afterwards.
7. As **Adunni**, open **Exceptions**: bills finalised with an exception, changed prices, and late work on services not on the bill, each with **Mark as reviewed**.
8. On a phone as **Chiamaka**, **Today** has a **Recently billed** list: a stylist who forgot to record work can still do it for 48 hours after the bill. It never changes the invoice.
9. Open **Invoices** in the desk menu and search by number, visit reference or name.

### Things to try in Phase 5

The 90-day history now has its payments: about 60% cash, 30% POS and 10% bank transfer, deposits on longer braids and installs, one payment reversed, two part refunds, one bill corrected with a refund, one bill voided and billed again, one transfer that never arrived, and up to three transfers from the last few days still waiting to be confirmed. A database that already had the Phase 4 history gets payments on its bills the next time you run `app:demo`; run `app:demo --fresh` for the full Phase 5 history.

1. Sign in as **Kemi**. Open a visit from the board and press **Record payment** before the bill is finalised: ₦10,000 cash is a part payment. Type "Cash given" to see the change to hand back. The receipt opens straight away with **PDF to print**, **WhatsApp** and **Email**.
2. Finalise the bill. The ₦10,000 already counts; **Payments** shows Total, Paid and Balance. Record the balance by POS with the slip number.
3. Press **WhatsApp** on a receipt. On a phone the PDF goes to the share sheet; on a computer WhatsApp opens with a link that works for 7 days without signing in.
4. Take a payment by bank transfer. It counts at once but shows **Unverified**. As **Adunni**, open **Admin > Transfers**, then **Confirm** it, or **Not received**, which reverses it and the visit owes the money again.
5. As **Kemi**, look for **Give refund** or **Reverse**: there are none. As **Ngozi**, reverse a payment Kemi took (with a reason), or give a part refund.
6. On a paid open visit, as **Ngozi**, remove an item: the dialog asks how the refund of the difference goes back, and saves both together.
7. As **Adunni**, open a paid invoice and press **Correct bill**: remove a product, check the new bill, and save with the refund. The invoice becomes `-R2`; **Original** still shows revision 1.
8. On an unpaid bill, **Void bill** keeps the number as voided and reopens the visit; finalising it again gives a new number.
9. As **Ngozi**, open any visit and press **Show every step** under **History**.

### Things to try in Phase 6

Every earlier day of the history now has its end-of-day closings: everyone who took or gave back money submits at 20:00, most days with a ₦5,000 float, and Ngozi or Adunni approves the next morning. Six days ago Kemi was ₦2,000 short in cash and said why; nine days ago a closing was returned ("Count the POS slip again"), corrected and approved; yesterday's are submitted and waiting for approval; today's stay in Draft. Review queue items older than 14 days are already marked reviewed. Run `app:demo --fresh` for the full Phase 6 history.

1. Sign in as **Adunni**. **Admin** opens on the **Dashboard**: billed, collected and owed for today, money by method, end of day, bank transfers, and the **Review queue** panel. Change the period to **This month**, then pick your own dates.
2. Open **Reports**. Each figure matches its dashboard tile. **Download CSV** opens in Excel.
3. Sign in as **Emeka**. Take a cash payment, then open **End of day**. The expected cash includes it. Enter a cash count ₦2,000 lower: the difference shows at once as **-₦2,000.00 short** and **Submit** asks for a note. Submit with a note, then try to record another payment for today: it is refused, with the reason.
4. As **Ngozi**, open **Closings**. Yesterday's are waiting. Open Emeka's: expected against declared per method, the transfer list and the history. **Return** it with a reason. As Emeka, correct and submit again. As Ngozi, **Approve**. Ngozi cannot approve a closing she submitted herself.
5. As **Adunni**, open the approved closing and **Reopen** it with a reason. Only the owner sees this button.
6. Open **Review queue**: the shortage from 6 days ago, removed items, reversals, refunds, the transfer that never arrived. **Mark as reviewed** with a note.
7. Open **Imports**, download the customer template, add three rows with one bad phone number and upload it: the check shows the bad row and saves nothing. Fix it, upload again and press **Import**.
8. Open **Audit** and search for **Refund given** in the last 90 days, or everything Ngozi did yesterday.

### Things to try in Phase 7

The history now has three bonus rules and bonus months: **Stylists 5%** (5% of monthly allocated contribution for employees), **Busy month bonus** (₦10,000 for 60 or more services in a month) and **Tiered example** (switched off). Three months back is paid, two months back is approved, and last month is calculated by Ngozi and waiting for Adunni. Three days after the approved month was approved, Ngozi corrected a shared service from it (60/40): the difference shows as adjustments carried into last month's bonuses. Run `app:demo --fresh` for the full Phase 7 history.

1. Sign in as **Chiamaka** on a phone. **My performance**: this month's services, customers, allocated and collected contribution, each with what it means. Her approved and paid bonuses are underneath.
2. Sign in as **Adunni**. **Performance**, **This month**: everyone side by side; the line at the top says the staff figures add up to the revenue report. Open a person for their services and categories. **Download CSV**.
3. **Bonuses › Rules**: open **Stylists 5%**, then **New rule**. Choose tiers, and in **Try it** enter ₦600,000: the tiered example pays ₦11,000.
4. **Bonuses**: open last month's **Stylists 5%**. Two people carry an adjustment from the correction (one plus, one minus); press **How** to see the bills used and the adjustment. **Approve all**, then **Record payment** for one person.
5. **Bonuses › Adjustments**: the two adjustments, where they came from and where they were used.
6. As **Ngozi**, try to approve a period she calculated: she has no approve button (only the owner approves bonuses).
7. **Dashboard**: the **Staff** and **Bonuses** cards.

## What is in it, phase by phase

| Phase | Adds |
|---|---|
| P0 | Staff login accounts. The full price list and calculation scenarios (`app:demo:calc`). |
| P1 | Roles for every account, phone sign-in, the salon's profile and default settings, tax switched off (turn on VAT 7.5% to try it) |
| P2 | The price list in the database (5 service and 2 product categories, variants, products, credit splits) and 150 customers. A few share a phone number, as family members booked on one phone do, and some have no phone |
| P3 | Today's visits in every state: waiting, done by one, done by three, disputed, and an extra service waiting for approval. Added once per day, so running `app:demo` again tomorrow adds a new morning |
| P4 | About 90 days of billed visits (around 1,500): about 15 a weekday, about 31 on Saturdays, a few on Sundays; three-person braids; extra services approved and rejected; discounts within and above caps; changed prices; a few cancelled visits; a bill finalised with an exception every 12 days. Added once; `--vat` bills them with VAT at 7.5% |
| P5 | Payments on that history through the real actions: deposits, cash, POS and transfers (most confirmed, a few still waiting, one not received), a reversal, two refunds, a corrected bill and a voided one |
| P6 | End-of-day closings for every earlier day through the real actions: floats, a ₦2,000 cash shortage, a returned and resubmitted closing, yesterday's waiting for approval, today's in Draft; older Review queue items reviewed |
| P7 (now) | Three bonus rules (one switched off); bonus months on the history through the real actions: one paid, one approved, last month calculated; a correction after approval that becomes adjustments |

## The price list

Prices are plausible Lagos mid-range prices for late 2026. Edit them in **Admin > Catalogue**. Running `app:demo` again puts the demo prices back; `--fresh` resets everything.

| Category | Examples |
|---|---|
| Braids | Knotless (S/M/L) ₦55,000 / ₦40,000 / ₦30,000; Box braids from ₦25,000; Boho knotless ₦65,000; Ghana weaving; Cornrows |
| Wigs and installs | Frontal install ₦25,000; Closure install ₦15,000; Revamp; Customisation; Sew-in |
| Hair care | Silk press ₦18,000; Relaxer retouch; Treatment; Twist-out; Loc retwist |
| Nails | Manicure ₦7,000; Pedicure ₦9,000; Gel; Acrylic (short or long); Refill; Nail art |
| Lashes and makeup | Classic and volume lashes; Soft glam ₦25,000; Bridal ₦120,000; Gele tying ₦8,000 |
| Products | X-pression hair (pack) ₦3,500; Pre-stretched hair; Edge control; Leave-in; Lace glue; Lash glue |

The full list is in `backend/database/seeders/Demo/Data/catalogue.php`.

## Everything is fictional

- Names, the salon and its address details are invented.
- Emails use the reserved `.test` domain, so no message can ever be delivered.
- Phone numbers use real Nigerian network prefixes and a fixed `000` block, for example `0803 000 4821`. Nigeria has no reserved fictional range, so a demo number could in principle belong to someone. **Never use demo data to send real SMS or WhatsApp messages.**
- The bank account on demo receipts is `0000000000` at "Demo Bank".
- Transfer and POS references only copy the *style* of real alerts.
