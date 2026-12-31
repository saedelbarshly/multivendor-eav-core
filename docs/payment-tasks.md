# Payment tasks

Branch: `fix/payment-cycle`

The system is in beta, so there is no old data to repair. Online payment keeps accepting every payment for now. A test gateway that copies the real cycle comes after this branch.

Tick a box when the code and its tests are done.

## 1. Wallet

Two requests at the same moment can spend the same balance, because the balance is read without a lock and written back as a full number.

- [x] Lock the wallet row and read it again inside the transaction, in `deposit`, `withdrawal`, `hold` and `release` (`app/Services/General/WalletService.php`).
- [x] Make `AddVendorWalletOnCreditPaid` use `WalletService` instead of changing the balance itself.
- [x] Let that listener fail and retry when an error happens, without adding the money twice.
- [x] Make `WalletPayment::preCheckPayment` check the available balance (balance minus held) and handle a user who has no wallet.
- [x] Found while testing: lock the withdrawal request in `WithdrawalService::approve` and `reject`. Two approvals of the same request at the same moment took the money twice when the user had another pending request.

Tests: a `WalletService` that was loaded before another withdrawal must not spend the old balance. SQLite ignores row locks, so ten parallel requests were also tried on MySQL 8.4.

## 2. Payment core

`Payment` knows every payable type by name in a `match`. A new type that is not added there takes the money and does nothing.

- [x] Add a `Payable` interface with `payableAmount()`, `payer()`, `onPaid(Payment $payment)` and `onPaymentFailed(Payment $payment, string $reason)`.
- [x] Implement it on `OrderGroup`, `Subscription` and `ClientCredit`, and remove both `match` blocks from `Payment`.
- [x] Set `amount` on the subscription when a client subscribes. Only the vendor endpoint sets it today.
- [x] Make each payment method return a result: paid, waiting or failed. The waiting result can carry a payment link, for the test gateway later.
- [x] Add `PaymentService` with start, confirm, fail and refund. Confirm locks the payment row and runs once, even if it is called twice.
- [x] Create every payment as `not_paid` with `paid_amount` 0. Only confirm changes them.
- [x] Keep the failed payment row. Today every caller rolls it back.
- [x] Move orders, both subscribe endpoints and credit repayment to `PaymentService`.

How to make a model payable: implement `Payable` on it, then call `PaymentService::create` in the transaction that saves the model and `PaymentService::start` after that transaction ends.

Tests: each payable type with each method it accepts, a failed payment that stays in the table, and confirm called twice.

## 3. Cash on delivery and driver custody

A cash order is marked paid when it is created, and nothing records that the driver holds the cash.

- [x] Keep a cash payment `not_paid` until the order is closed.
- [x] Add a table of driver cash movements: driver, order group, type (`collected` or `handed_over`), amount, who recorded it, note. The balance is the sum of the movements and is not stored.
- [x] When the driver completes a cash order, confirm the payment and add a `collected` movement for the full amount in the same transaction. An order group can have one `collected` movement only.
- [x] Keep the shipping deposit in the driver's wallet as it is. Custody is separate from the wallet.
- [x] When an admin closes a cash order as `received`, confirm the payment with no custody.
- [x] Refuse a new cash order when the driver's custody has reached `max_debt`. The new order's total is not counted. Paid orders are still allowed, and so is finishing the current ones.
- [x] Admin endpoints: list custody per driver, show the movements, record a handover. A handover can be partial and cannot be more than the balance.
- [x] Driver endpoint: own balance and movements.
- [x] Check in the driver's `update` and `cancel` that the order belongs to that driver. Accepting a new order stays open to all drivers, with a lock so that two drivers cannot take the same one.

Routes: `GET /api/dashboard/admin/driver-cash`, `GET /api/dashboard/admin/driver-cash/{driver}`, `POST /api/dashboard/admin/driver-cash/{driver}/handover` and `GET /api/app/driver/cash`.

Found while working, to decide:

- [ ] Pickup orders paid in cash. The client pays the vendor, and the vendor's wallet also gets the payout, so the vendor has the money twice. The payment is confirmed now, but nothing records the cash that the vendor holds.
- [ ] An admin cannot close an order. `processing` does not allow `in_warehouse`, and `delivered` does not allow `received`, so the route answers that the order cannot move. The cash part is ready for when it can.

Tests: the full cash cycle, closing twice, the `max_debt` limit, a partial handover, a handover above the balance, and a driver who touches another driver's order.

## 4. Refunds

Cancelling a cash order adds its total to the client's wallet, although the client paid nothing.

- [x] Send cancel and return refunds through `PaymentService::refund`. A refund cannot be more than `paid_amount` minus `refund_amount`.
- [x] Update `refund_amount` when the whole group is cancelled too. Today only the sub-order cancel does it.
- [x] Replace `can_cancel_or_return`, which does not exist on `OrderGroup`, so clients can cancel and return again. The rule stays the same: no coupon and no deferred payment.
- [x] Check that the order belongs to the client who cancels or returns it.

- [x] Found while working: an admin could not cancel a whole order, because the route compared a text with an enum.
- [x] Found while working: a client could ask to return more units than the order has, and one return could be delivered twice.

To decide:

- [ ] The app has no route for returns. `ReturnController` for clients is written and its rules are tested, but nothing in `routes/api/app/client.php` leads to it.
- [ ] `GET orders/{id}` in the client app shows the order of any client. It does not check the owner.

Tests: cancel an unpaid cash order (refund 0), cancel a wallet order in parts and then in full, return an item from a completed order, and a client who touches another client's order.

## 5. Deferred payment

Every deferred order fails, because one check wants the credit to be `active` and the next one wants `pending`. Credits are created as `pending`.

- [x] Create credits as `active`, and use `active` in `DeferredPaymentService` and `CartVendorResource`.
- [x] Charge only the shipping online. The rest is recorded as credit. The payment is `partially_paid`.
- [x] When a vendor or an admin cancels, refund the shipping that was paid and lower the used credit for that vendor's order. `reverseDeferredPayment` exists but nothing calls it, and it reverses the whole group.
- [x] On repayment, give the vendor the `vendor_payout` of those orders. The commission is taken, and the platform carries the coupon discount, as in a normal order.

- [x] A client repays completed orders only. A repayment remembers its orders, so an order that is completed later waits for the next one. An open order stays on the credit.
- [x] The order dashboards show the deferred part of every vendor, not only the first one.

To decide:

- [ ] A credit closes as `paid` when nothing is left on it, and the vendor cannot add a second one for the same client. The client can then never buy on credit from that vendor again. This was so before.
- [ ] `GET deferred-invoices/{id}/credits` in the client app shows the credits of any client. It does not check the owner.
- [ ] The payment statistics count `paid`, `not_paid` and `failed`. A deferred order that is not repaid yet is `partially_paid` and appears in none of them.

Tests: a deferred order from start to repayment, cancel one vendor out of two, and the vendor's amount with a commission and a coupon.

## 6. Repeated requests

The cart is not cleared after an order, so a second tap creates a second order.

- [x] Clear the cart when the order is created.
- [x] Lock the cart row while the order is being created, so the second request finds it empty.
- [x] Do the same for subscriptions: lock the user row and check for an active subscription after the lock.
- [x] Lock the order in the vendor's `deliver`. Two requests for the last part of a pickup order can close it twice and pay the vendor twice.

- [x] Put the items back in the cart when the payment fails, unless the client started a new cart.
- [x] Check again when a subscription payment is confirmed, because two requests can both create a payment.

To decide:

- [ ] Different clients can buy more than the stock. The available quantity is checked without a lock: ten clients who ordered at the same moment from a stock of three all got their order.

Tests: send the same order twice, and subscribe twice.

## 7. Distance

The shipping price uses the `distance` that the app sends, so a client can lower it. The server does not calculate it today. A `distance()` helper exists in `app/Helpers/helpers.php`, but nothing calls it.

- [x] Calculate the straight-line distance on the server from the vendor and client locations, in the cart and in the order, and ignore the `distance` in the request.
- [x] Put the shipping calculation in one place. `CartService` and `OrderService` each have their own copy.
- [x] With more than one vendor, start at the vendor farthest from the client, go to the nearest vendor left each time, and end at the client.
- [x] A vendor with no coordinates adds no distance but still counts as a stop.
- [x] Fix the helper for two identical points, where rounding can make `acos` return NaN.
- [x] Keep the calculation behind one class, so a maps service can replace it later.

- [x] Show free shipping to a subscriber in the cart too. Only the order did it before.
- [x] Use only the client's own address in the cart. It accepted the address of any client.

The stop price is now part of every delivery with a known address. Before, a request with no distance paid only the fixed fee.

Tests: one vendor, two vendors, a request with a false `distance`, pickup orders (shipping 0), and the same price in the cart and the order.

## After this branch

- Test gateway: returns waiting with a link to a page that has success and failure, then calls our webhook.
- An "awaiting payment" order status that ends after 30 minutes and returns the stock. Admin and vendor notifications are sent after the payment.
- A maps service for the distance.
