# Billing a visit at the desk

For cashiers and supervisors. One page.

## The bill builds itself

Open the visit from the **Visits board**. Under the services and products is the **Bill**. The system works it out from what was put on the visit and what the staff recorded, so nothing can be left off by mistake. You cannot add or remove a line on the bill itself: change the visit instead.

![The bill on the visit page](phases/p4-screenshots/05-desk-bill-with-discount-and-vat.png)

## When the bill is blocked

**Things to check** lists anything that needs attention. Items marked **Stops the bill** must be sorted out before you can finalise:

| What it says | What to do |
|---|---|
| Not recorded by anyone yet | Ask the stylist to record it on their phone, or remove the service if it was not done. |
| Recorded work is disputed | Ask a supervisor to look at it. |
| Extra service waiting for approval | Ask a supervisor to approve or reject it in **Approvals**. |
| Work recorded on a removed service | A supervisor decides: put it back on the bill, or keep it removed. |

If the customer cannot wait, a **supervisor** can use **Finalise with exception** and say why. The owner sees every exception.

![A blocked bill](phases/p4-screenshots/01-desk-bill-blocked.png)

## Discounts

Use **Discount** next to a line, or **Discount on the bill**, choose a percentage or an amount, and give a reason.

- Up to your limit (for cashiers: 10%, and at most ₦5,000 on one bill), it counts at once.
- Above it, it shows **Waiting for approval** and the total stays the same until a supervisor approves it in **Approvals**. You are told the decision under the bell.
- A new discount on the same line, or on the whole bill, replaces the old one.

## Tax

When the owner switches VAT on in Settings, it is added to every taxable line automatically. You cannot remove it from one bill.

## Finalise

Check the total with the customer, then press **Finalise bill**. The invoice gets its number, for example INV-2026-00054, and can no longer be changed.

- If someone changed the bill on another screen at the same moment, you are told the new total. Check it and press again.
- **Open invoice** shows it; **PDF to print** opens the A4 invoice to print or save.
- Money already taken as a part payment counts towards the invoice automatically.

## Taking payment

Under the bill, **Payments** shows three figures: **Total**, **Paid** and **Balance**.

1. Press **Record payment**. Choose **Cash**, **POS** or **Bank transfer**. The amount starts at the balance; change it for a part payment.
2. For cash, type what the customer handed over in **Cash given** to see the change. Only the amount due is recorded.
3. For POS, type the slip number (RRN). For a transfer, type the sender's name or the reference on the alert.
4. Press **Record**. The receipt is ready: **PDF to print**, **WhatsApp** or **Email**.

- You can take money before the bill is finalised (a deposit). The receipt says "Part payment" and it counts towards the invoice.
- You cannot take more than the balance. A visit that is cancelled takes nothing.
- A transfer counts at once but shows **Unverified** until the owner confirms the money arrived. If it never arrives, the owner marks it **Not received** and the visit owes the money again.
- Pressing **Record** twice on a weak connection records the payment once.

## Receipts on WhatsApp and email

- **WhatsApp** on a phone sends the PDF itself. On a computer it opens WhatsApp with a link to the receipt, addressed to the customer's number when the salon has one. The link works for 7 days, without signing in, for that one document only.
- **Email** sends the PDF to the address you type (the customer's stored email is filled in). The screen says whether it was sent or failed.

## Mistakes and refunds

These need a supervisor or the owner; the desk does not have the buttons.

- **Reverse** cancels a payment entered by mistake. It stays on record, marked Reversed, and the balance goes back up. Nobody reverses a payment they took themselves.
- **Give refund** returns money in part or in full, with how it went back (cash, transfer or POS). Nobody refunds a visit they took money on.
- Removing an item, lowering a price or giving a discount on a paid visit that brings the bill below what was paid needs a refund of the difference at the same time. The dialog asks how it goes back.
- A visit with money paid cannot be cancelled until the money is refunded or reversed.

## After the bill

- Billing changes on a billed visit go through **Correct bill** on the invoice (supervisor or owner): remove, put back or add items, approve an extra service asked for after the bill, change a price or a discount within your own limit. **Check the new bill** shows old and new totals before anything is saved. The invoice becomes revision 2 (for example INV-2026-00054-R2); the original stays and can still be printed. If the new total is below what was paid, the refund is saved with it.
- The owner can **Void bill** when nothing has been paid on it: the number stays on record as voided, the visit reopens, and finalising it again gives a new number.
- A stylist who forgot to record work can still do it for 48 hours. It does not change the invoice; if it was on a service that is not on the bill, the owner is told.
- Every invoice is listed under **Invoices**, searchable by number, visit reference or name.

## End of day

Everyone who took or gave back money closes their own day. Open **End of day** before you go home.

1. The top shows what you **should have**, worked out from your own payments, reversals and refunds today: **Cash**, **POS** and **Bank transfer** separately. Money someone else took is on their closing, not yours.
2. **Opening float**: the cash you started with, if any. Leave it empty for ₦0. It is taken off your count.
3. **Cash counted**: everything in your drawer, float included.
4. **POS slip total**: the total on the terminal's end-of-day slip, or 0 if you took no POS payments. If the terminal is shared, a supervisor compares the slip with the day's total across everyone.
5. **Transfers**: check the list against the alerts and tick **This list is right**.
6. Each method shows **Matches**, or how much you are **over** or **short**, for example **-₦2,000.00 short**. When anything differs, write what happened in the note.
7. Press **Save for later** to keep your figures and come back, or **Submit end of day** when you are done.

After you submit:

- Your closing is read-only and you cannot record another payment, refund or reversal for that day. The screen says why. Tomorrow works as normal.
- A supervisor approves it, or **returns** it with a reason. A returned closing shows the reason at the top: correct it and submit again.
- If you forget, it stays in Draft. You and the supervisor are reminded the next morning, and the owner sees it on the dashboard.
