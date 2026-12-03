# Navigation review

**Date:** 2026-12-03
**Status:** N1, N2, N3, N5 and N7 built on 2026-12-03, inside the new plum and gold design ("bizzmag rebrand" canvas). N4, N6 and N8 not built.
**Why:** you found it hard to reach some pages (bills, invoices not yet paid, and more). Four fixes are already built in P7 (section 1). This review goes through every menu and proposes the rest (section 3).

## 1. Already built in P7

| Fix | Where |
|---|---|
| **Unpaid bills**: Invoices has a **Show: Not fully paid** choice; every invoice shows Paid, Part paid with the amount owed, Unpaid or Voided; the menu shows how many bills owe money next to **Invoices**. | Front desk › Invoices |
| **Find**: one box in the top bar of the Front desk and Admin areas. Type a visit reference (V-...), an invoice number (INV-...) or a customer's name (or phone, for people allowed to see phones) and jump to it. | Every desk and admin page |
| **Billed, money owed** in the visit board's Show list. | Front desk › Visits |
| **Waiting for you**: tiles at the top of Admin with counts (approvals, Review queue, unpaid bills, closings to approve, transfers to confirm, bonuses to approve and to pay). The same counts show next to the menu links. | Admin home and menus |

## 2. How the menus work today

The app has three areas, and each has its own menu:

| Area | Menu today | Who |
|---|---|---|
| **Staff** (phone, bottom bar) | Today, My work, My performance | Stylists and technicians; anyone with a staff profile |
| **Front desk** | Visits, New visit, Invoices, Customers, End of day | Cashiers, supervisors, the owner |
| **Admin** | Dashboard, Approvals, Review queue, Closings, Transfers, Reports, Performance, Bonuses, Catalogue, Customers, Staff, Roles, Settings, Imports, Audit (15 links in one row) | Supervisors and the owner |

## 3. What is hard to reach, and what I propose

| # | Problem | Proposal | Size |
|---|---|---|---|
| N1 | **Bills and visits are only in the Front desk area.** In Admin there is no link to Visits or Invoices, so the owner has to know to switch areas first. | Add **Visits** and **Invoices** to the Admin menu (they open the same pages). **Recommended.** | Small |
| N2 | **On a phone you cannot switch area.** The links to the other areas are hidden on small screens, so an owner or supervisor on a phone is stuck in one area. | A **Switch area** menu in the top bar on phones. **Recommended.** | Small |
| N3 | **The Admin menu is one long row of 15 links.** Related pages are far apart (Closings and Transfers are money; Staff, Roles, Performance and Bonuses are people). | Group the Admin menu under four headings: **Today** (Dashboard, Approvals, Review queue), **Money** (Closings, Transfers, Reports, Visits, Invoices), **People** (Staff, Roles, Performance, Bonuses), **Setup** (Catalogue, Customers, Settings, Imports, Audit). On a phone they fold into one menu. **Recommended.** | Medium |
| N4 | **No list of payments and receipts at the desk.** To find "yesterday's receipts" or "every POS payment today" you have to open each visit; the payments report is owner only. | **Front desk › Payments**: payments by day and method, each with its receipt and visit, for people who can record payments. It shows only what the desk already sees on each visit. | Medium |
| N5 | **From a visit there is no quick way to its invoice, receipt or customer.** The links are inside the panels, low on the page. | Put **Invoice**, **Receipts** and **Customer** links at the top of every visit page. **Recommended.** | Small |
| N6 | **A customer's history is two clicks deep.** Customers open in an edit form; their past visits and what they owe are underneath. | Open a customer on a **profile** first (visits, money owed, contact), with **Edit** as a button. | Medium |
| N7 | **End-of-day notifications open nothing.** "Your end of day was returned" and "not submitted yet" have no visit, so tapping them does nothing. | They open **End of day** (for the person) or **Closings** (for approvers). **Recommended.** | Small |
| N8 | **The supervisor's day starts in two areas.** Approvals and closings are in Admin, the visits in the Front desk. | Make Admin the supervisor's home page, with the **Waiting for you** tiles (now built) and N1. Optional: N3 makes this one menu. | Small |

## 4. What was built

Chosen: N1, N2, N3, N5 and N7, fitted to the design canvas (dark side menu, top bar with search and area switch, Manrope and Inter, plum and gold).

| # | As built |
|---|---|
| N1 | Admin › Money › **Visits** and **Invoices** open the same board and list inside Admin (`/admin/visits/`, `/admin/invoices/`), and a visit or invoice opened from there stays in Admin (`/admin/visit/`, `/admin/invoice/`). The Unpaid bills tile opens Admin › Invoices with Not fully paid chosen. |
| N2 | On a phone the side menu is behind a **menu button** in the top bar; it opens the same menu with the **Admin / Front desk / Staff** switch at the top. In the Staff area the menu button holds the switch, My account and Sign out. On wider screens the switch sits in the top bar. |
| N3 | The Admin menu is grouped as the design names them: **Overview** (Dashboard, Approvals, Review queue), **Money** (Visits, Invoices, Closings, Transfers, Reports), **Team** (Performance, Bonuses, Staff, Roles), **Salon** (Catalogue, Customers, Settings, Imports, Audit). It folds to icons, remembered on the device. |
| N5 | Every visit shows **Invoice INV-...** (or **Bill** before billing), **Payments and receipts** and **Customer** links under its heading, each only for people who can open it. |
| N7 | End-of-day notifications open **End of day** for the person and **Closings** for approvers. New notifications carry who they are for; older ones are told apart by their title. |

**Renamed:** "Needs attention" is now **Review queue** (menu, dashboard, page at `/admin/review-queue/`, API key `review_queue`), at the owner's request. Approved records (SRS, PRD, P6 plan and report) keep the old name.

Also from the design: the side menu counts, the search bar with Ctrl K, the gold **New visit** button at the desk, the staff bottom bar, the sign-in page and the loading screen.

## 5. What I needed from you (answered)

Tell me which of N1 to N8 to build (for example "N1, N2, N3, N5"). I recommend **N1, N2, N3, N5 and N7** now, with P7: they are small, change no permissions and remove most of the switching between areas. N4 and N6 can follow in P8 if you prefer to keep P7 to its plan.

If something you were looking for is not in this list, tell me the page or the question you were trying to answer ("which customers owe us money?", "what did Kemi take yesterday?") and I will add it here.
