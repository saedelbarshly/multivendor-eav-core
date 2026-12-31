# Multi-vendor e-commerce API

A Laravel 12 API for a store with many vendors. Clients, drivers, vendors and admins each have their own endpoints.

## How products work

What a product is, what it costs and where its stock went are kept in separate tables. Each part can change without erasing what came before it.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/product-model-dark.svg">
  <img alt="A product has many variants. Features and feature values describe each variant. Prices, offers, batches and stock movements attach to the variant." src="docs/images/product-model-light.svg">
</picture>

| Part | Tables | What it holds |
| --- | --- | --- |
| Product | `products` | Name, vendor, category and brand. Its type is `simple` or `variant`. |
| Feature | `features` | An attribute, such as weight or grind. It can belong to a category. |
| Feature value | `feature_values` | One allowed value of a feature, such as 1 kg. |
| Variant | `variants`, `variant_features` | One version a client can buy, with one value for each of its features. |
| Price | `prices` | Every price the item has had. The newest active row is the current one. |
| Offer | `offers` | A percentage discount with a start and an end date. |
| Batch | `inventories` | A quantity that arrived together, with its batch number and expiry date. |
| Movement | `inventory_movements` | Every change to the stock of a batch. |
| Coupon | `coupons` | A code for the whole cart. It can be limited to a vendor, a category, a brand or a first order. |

### An EAV model with rules

Features follow the entity, attribute, value (EAV) pattern. The variant is the entity, the feature is the attribute and the feature value is the value.

A plain EAV table accepts any text, so "1kg" and "1 KG" become two different values. This version is stricter:

- A value has to come from `feature_values` and belong to the feature it is used with. Nobody types it by hand.
- A variant can use each feature once, and two variants of a product can't have the same combination.
- Feature names and values are translated, so Arabic and English clients see the same variant in their own language.
- Prices, offers and stock are not attributes. They change over time, so they have their own tables with proper number and date columns.

### What one sale writes

This is a sale of 22 units with a 10% offer and a 10% coupon on the cart.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/product-sale-dark.svg">
  <img alt="The order line stores the price, the offer and the discounts. The sale takes 20 units from the batch that expires first and 2 from the next one. Each step is a new movement." src="docs/images/product-sale-light.svg">
</picture>

Stock leaves the batch that expires first. If that batch runs out, the rest comes from the next one, and batches with no expiry date are used last. The coupon applies to the cart, then each order line gets its share.

### Stock is a sum, not a column

No table has a "stock" number that code can overwrite. The available quantity is added up from the movements:

```text
available = in + return - sale - expired
```

| Movement | When it is written | Effect on stock |
| --- | --- | --- |
| `in` | A new batch arrives | Adds |
| `sale` | An order line is created | Subtracts |
| `return` | An order is cancelled or fails, or an item comes back in good condition | Adds |
| `expired` | The nightly job finds units left in a batch past its date | Subtracts |
| `damage` | An item comes back and can't be sold again | None, because the sale already took it out |

### Why it is built this way

- New attributes don't need a migration. An admin adds a feature and its values, and vendors can use them right away.
- Old orders stay correct. A new price is a new row, and each order line keeps the price, the offer and a copy of the product as they were at the time.
- Sold units can be traced. Each sale movement points to its batch and its order line, so you can see which orders a bad batch went to.
- Simple products and variants share the same code. Prices, offers, batches and movements link to either one through `model_type` and `model_id`.
- Reports need no extra bookkeeping. Price history, days of stock left and reorder points all come from the same rows.

The cost is on reads. Stock is calculated each time, so a page that lists many variants runs more queries than it would with a stock column.

### Where to find it in the code

| What | File |
| --- | --- |
| Current price, current offer and available stock | [`app/Models/Variant.php`](app/Models/Variant.php) |
| Taking stock from the batch that expires first | [`app/Observers/OrderItemObserver.php`](app/Observers/OrderItemObserver.php) |
| What an order line saves | [`app/DTO/Order/OrderItemData.php`](app/DTO/Order/OrderItemData.php) |
| Checking the features of a variant | [`app/Traits/ValidatesVariantFeatures.php`](app/Traits/ValidatesVariantFeatures.php) |
| Putting stock back after a cancelled or failed order | [`app/States/Order/SubOrder/Contracts/OrderState.php`](app/States/Order/SubOrder/Contracts/OrderState.php) |
| Returns, damage and exchanges | [`app/States/Return/DeliveredState.php`](app/States/Return/DeliveredState.php) |
| Writing off expired batches every night | [`app/Console/Commands/CheckExpiredInventory.php`](app/Console/Commands/CheckExpiredInventory.php) |

## How uploads work

A file is uploaded first and linked to a record later. The client sends the file to the media module, gets an id back, and sends that id with the form like any other field. One `media` table holds the files of every model, so no other table has an image column.

```mermaid
flowchart LR
    client([Client]) -->|"1. sends the file"| upload["MediaController<br>MediaService"]
    upload -->|stores it| disk[("public disk")]
    upload -->|adds a row| media[("media table")]
    client -->|"2. sends the id with the form"| owner["Brand, Product, User...<br>MediaTrait"]
    owner -->|links the row| media
    cleanup["attachment:clean<br>every night"] -->|deletes unused rows| media
    media -->|MediaObserver deletes the file| disk
```

This is how a new brand gets its image:

1. The client sends `file`, `media_type` and `model` to `POST /api/general/media`. The module checks the file, stores it and adds a row that belongs to no record yet. The response has the id of that row, which is a UUID.
2. The client creates the brand with that id in the `image` field.
3. When the brand is saved, `UploadMediaObserver` finds `image` in the request and links the row to the brand.
4. `$brand->image` now returns the id, the link and the type of the file.

### Adding files to a model

The model says which files it has. It needs no migration and no upload code in the controller:

```php
class Brand extends Model
{
    use MediaTrait;

    protected array $mediaColumns = [
        'image' => [
            'is_single' => true,
            'type'      => 'image',
            'option'    => 'image',
            'default'   => null,
        ],
    ];
}
```

With `is_single` set to `false` the field holds a list, such as the gallery of a product. New ids are added to the list, and the files already in it stay until they are deleted one by one. `default` is a link to return when a single field has no file. `option` is the name saved in the `media` table, so keep it the same as the key.

The observer only sees fields that have the same name in the request. Anywhere else, link the file yourself with `$driver->syncMedia($id, 'license')`.

### Who can delete a file

`DELETE /api/general/media/{id}` deletes a file. Sending its id as `deleted_media` with a new upload does the same.

A file that isn't linked yet needs only its id, so a driver can change a document before registering. A linked file can be deleted by an admin, by the user who linked it or by the owner of the record. The owner is the `user_id` of the record. A model that keeps its owner somewhere else overrides `mediaOwnerId()`, as `Variant` does.

### What happens to each type

| `media_type` | What the module does | Folder | Size limit |
| --- | --- | --- | --- |
| `image` | Fixes the rotation, resizes it if asked and saves it as WebP. SVG and GIF files keep their format. | `images` | 10 MB, or 2 MB for SVG |
| `video` | Keeps the file. If asked, it adds a thumbnail and HLS streams from 240p to 1080p. | `videos` | 100 MB |
| `audio` | Keeps the file. | `audio` | 25 MB |
| `file` | Keeps the file. This is the type for PDFs, Office documents and archives. | `files` | 10 MB for documents |

The size, dimensions and duration in the row are read from the stored file, not from what the client says about it.

### Why uploads are built this way

- Forms stay plain JSON. If a form fails validation, the client sends the same id again and doesn't upload the file twice.
- People can upload before they have an account. Drivers send their documents this way while they register.
- Saving twice is safe. In a single field, sending the current id keeps the file and a new id replaces it. An empty field changes nothing. An id that belongs to another record is ignored, so one record can't take a file from another.
- Rows and files stay in step. A file is deleted only after the database transaction commits, so a change that is rolled back keeps its image. Deleting a record deletes its files too, with their thumbnails and streams.
- Forgotten uploads don't pile up. Every night `attachment:clean` deletes files that are more than a day old and were never linked. It skips the ones waiting in a vendor's profile update request.
- Lists stay fast. `with('media')` loads the files of a whole page in one query, and `BaseApiController` adds it to its lists.
- An upload can't run as code. Its name is replaced with a UUID, its extension has to be on a fixed list, and an SVG with a script in it is refused. nginx serves the folder as plain files and never passes it to PHP.

The costs are these:

- Video conversion runs inside the upload request, with one ffmpeg run for each quality, and nginx waits 300 seconds at most. Long videos would need a queued job.
- Files live on the server's own disk. `MediaService` writes to `storage/app/public` directly, so moving to S3 means changing that class and the links in `MediaTrait`.
- Every file is public. A UUID makes a link hard to guess, but anyone who has the link can open it.
- The cleanup depends on model events. `Media::where(...)->delete()` skips them and leaves the files on the disk, so load the rows and delete them one by one.

### Where to find the media code

| What | File |
| --- | --- |
| Upload and delete endpoints | [`modules/Media/Http/Controllers/MediaController.php`](modules/Media/Http/Controllers/MediaController.php) |
| Who can delete a file | [`modules/Media/Models/Media.php`](modules/Media/Models/Media.php) |
| Checking, converting and storing files | [`modules/Media/Services/MediaService.php`](modules/Media/Services/MediaService.php) |
| `syncMedia` and reading `$brand->image` | [`modules/Media/Traits/MediaTrait.php`](modules/Media/Traits/MediaTrait.php) |
| Linking files when a record is saved, deleting them with it | [`modules/Media/Observers/UploadMediaObserver.php`](modules/Media/Observers/UploadMediaObserver.php) |
| Deleting the file, the thumbnail and the streams | [`modules/Media/Observers/MediaObserver.php`](modules/Media/Observers/MediaObserver.php) |
| Which models a file can be uploaded for | [`modules/Media/Services/ModelService.php`](modules/Media/Services/ModelService.php) |
| The nightly cleanup | [`app/Console/Commands/CleanAttachment.php`](app/Console/Commands/CleanAttachment.php) |
| Tests | [`tests/Feature/MediaTest.php`](tests/Feature/MediaTest.php) |

## How notifications work

The app decides who gets a message and what it says. The notification module delivers it. It is built on Laravel notifications, with its own channels for Firebase and for live events.

```mermaid
flowchart LR
    event["Order, return, wallet...<br>GeneralNotification"] -->|one job per user and channel| jobs[("jobs table")]
    admin["Message from an admin<br>ManagementNotification"] -->|users in groups of 1000| jobs
    jobs -->|database| rows[("notifications table")]
    jobs -->|redis| socket["socket server"] --> screen([Open dashboard or app])
    jobs -->|fcm| firebase["Firebase"] --> phone([Phone or browser])
    jobs -->|mail| inbox([Email inbox])
```

There are two kinds of notification. An automatic one is sent by the code when something happens, such as an order on its way. A broadcast is written by an admin.

This is how an automatic one is sent:

1. The order changes state, and a method in `NotificationMessages` builds the message.
2. `notifySafely` sends it to the user as a `GeneralNotification`. The type of the user decides the channels.
3. Laravel adds one job for each channel, and the `queue` worker delivers them.

This is how a broadcast is sent:

1. An admin sends the text in every language to `POST /api/dashboard/admin/sender-notifications`, with a `channel` and a `type` (`all`, `client`, `vendor` or `driver`). If `user_ids` has ids in it, the message goes to those users and `type` is ignored.
2. The message is saved in `notification_groups` and the admin gets a response right away.
3. `ManagementNotificationJob` finds the active users and splits them into groups of 1000. Admins are never included.
4. Each user gets a `ManagementNotification` that points back to the group, so the dashboard can show who received it and who read it.

### Which channel reaches whom

| Channel | What it does | Automatic | Broadcast |
| --- | --- | --- | --- |
| `database` | Saves the row that the notification lists read | Everyone | Everyone |
| `redis` | Sends a live event through the socket server | Admins and vendors | Everyone |
| `fcm` | Sends a push to every device the user is logged in on | Clients, drivers and guests | Clients, drivers and guests |
| `mail` | Sends an email | Not used | Users with a valid email |

For a broadcast, the admin picks `all`, `email` or `notification`. The last one means `redis` and `fcm`. The `database` row is saved in every case.

Users can turn notifications off, which sets `is_notify` to false. Automatic notifications then skip `fcm`, and broadcasts skip everything except `database`.

`fcm` needs the Firebase service account file at `storage/app/firebase.json`. Without it each push is logged as an error, and the other channels still work. To try a push on one device, run `php artisan fcm:send <token> android`.

### Adding a notification

Add a method to `NotificationMessages`:

```php
public static function clientOrderPacked($orderGroup): array
{
    return [
        'title'       => 'Order :number is packed',
        'body'        => 'A driver will pick it up soon.',
        'notify_type' => 'order',
        'notify_id'   => $orderGroup->id,
        'icon'        => getNotificationIcon('accept.png'),
        'params'      => ['number' => $orderGroup->number],
    ];
}
```

Then send it:

```php
notifySafely($orderGroup->client, new GeneralNotification(NotificationMessages::clientOrderPacked($orderGroup)));
```

Write the title and the body in English and add the Arabic to `lang/ar.json`. A text that is missing there reaches Arabic users in English. Don't wrap the texts in `__()`, because that translates them to the language of the person who caused the notification.

### Listening to live events

Connect with the login token from the API. The socket server checks it and puts the user in a room of their own:

```js
const socket = io(url, { auth: { token } });

socket.on(`notification:${userId}`, ({ title, body, notify_type, notify_id }) => {
  // title and body are already in the user's language
});
```

### Why notifications are built this way

- An order that is refused sends nothing. The `jobs` table is in the same database as the orders, so a transaction that is rolled back takes its notifications with it.
- A problem in one channel stays there. Each channel has its own job, so the row is still saved when Firebase is down.
- Texts are translated late. An automatic notification is saved as the English text and its values, and a broadcast is saved in every language. A push uses the `locale` of the user, and a list uses the `Accept-Language` of the request.
- A broadcast can be taken back. Deleting it also deletes it from the list of every user who got it. A push or an email that was already delivered stays where it is.

The costs are these:

- A push that fails is logged and not sent again. Tokens that Firebase rejects stay in the `devices` table and are tried every time.
- Live events are not stored. A user who isn't connected misses the event and finds the notification in the list later.
- Broadcasts and automatic notifications share the `default` queue. A broadcast to 1000 clients can add 4000 jobs, and a new order's notification waits behind them.
- Every night `notifications:delete` deletes rows that are more than a month old. The counts of a broadcast come from those rows, so an old broadcast shows zero recipients.
- Login accepts `huawei` as a device type, but those devices get no push.
- An order is saved before it is paid. If the payment then fails, the admins and the vendors have already been told about a new order.
- A refused order stays silent only while the queue is in the database. If you move the queue to Redis, set `after_commit` to `true` for it in `config/queue.php`.

### Where to find the notification code

| What | File |
| --- | --- |
| The text of every automatic notification | [`app/Services/General/NotificationMessages.php`](app/Services/General/NotificationMessages.php) |
| The two kinds of notification | [`app/Notifications`](app/Notifications) |
| Channels of an automatic notification | [`modules/Notification/Traits/NotificationChannelResolver.php`](modules/Notification/Traits/NotificationChannelResolver.php) |
| Creating, listing and deleting broadcasts | [`app/Http/Controllers/Api/Dashboard/Admin/Notification/SentNotificationController.php`](app/Http/Controllers/Api/Dashboard/Admin/Notification/SentNotificationController.php) |
| Splitting a broadcast into groups | [`modules/Notification/Jobs/ManagementNotificationJob.php`](modules/Notification/Jobs/ManagementNotificationJob.php) |
| Saving the row with the id of its broadcast | [`modules/Notification/Broadcasting/GroupNotification.php`](modules/Notification/Broadcasting/GroupNotification.php) |
| Publishing live events | [`modules/Notification/Broadcasting/RedisChannel.php`](modules/Notification/Broadcasting/RedisChannel.php) |
| Sending pushes to Android, iOS and web | [`modules/Notification/Broadcasting/FCMChannel.php`](modules/Notification/Broadcasting/FCMChannel.php) |
| Signing in to Firebase | [`modules/Notification/Services/FcmTokenProvider.php`](modules/Notification/Services/FcmTokenProvider.php) |
| Socket server and its token check | [`socketio`](socketio) |
| The nightly cleanup | [`app/Console/Commands/DeleteOldNotification.php`](app/Console/Commands/DeleteOldNotification.php) |
| Tests | [`tests/Feature/NotificationTest.php`](tests/Feature/NotificationTest.php) |

## How payments work

A client can pay for an order, a subscription or a debt to a vendor, with four payment methods. The payment code doesn't know which of them it is handling. The model says how much it costs and what happens after the payment, and the method says how the money is taken.

```mermaid
flowchart LR
    payable["Order, subscription, credit<br>Payable"] -->|"1. create"| row[("payments table<br>not_paid")]
    row -->|"2. start"| method{"Payment method"}
    method -->|"wallet, online,<br>deferred"| confirm["confirm"]
    method -->|"cash: waits until<br>the order is closed"| cash["DriverCashService"]
    cash --> confirm
    method -->|refused| fail["fail"]
    confirm -->|"takes the money"| paid["onPaid<br>on the model"]
    fail -->|"gives back what<br>was reserved"| failed["onPaymentFailed<br>on the model"]
```

This is how an order is paid:

1. `OrderService` locks the cart and the products, checks the stock and saves the order. In the same transaction `PaymentService::create` adds a payment that is `not_paid`. The stock, the coupon and any credit are reserved, and the cart is emptied.
2. After that transaction ends, `PaymentService::start` asks the payment method for the money. The answer is paid, waiting or failed.
3. If it is paid, `confirm` locks the payment, takes the money, marks it as paid and calls `onPaid` on the order, all in one transaction. If any of these fails, none of them happened.
4. If it is waiting, nothing changes until someone calls `confirm`. For cash, that is when the order is closed.
5. If it failed, `fail` keeps the payment with its reason and calls `onPaymentFailed`. The order becomes `failed`, and the stock, the coupon, the credit and the cart items go back.

### The status of a payment

```mermaid
stateDiagram-v2
    direction LR
    [*] --> not_paid: create
    not_paid --> paid: confirm
    not_paid --> partially_paid: confirm a deferred order
    not_paid --> failed: fail
    partially_paid --> paid: every vendor is repaid
```

`confirm` does nothing the second time, so a repeated call is safe. A failed payment can't be confirmed later. A refund doesn't change the status. It is added to `refund_amount`.

### What each method does

| Method | Answer | When the money moves |
| --- | --- | --- |
| `wallet` | Paid, or failed if the available balance is too low | At once, from the client's wallet |
| `online` | Paid | Nowhere yet. This is a simulation that accepts every payment. |
| `cod` | Waiting | When the order is closed |
| `deferred` | Paid, for the shipping only | The rest goes on the client's credit and is repaid after the order is completed |

### Who gets the money

This is an order of 100 with 15 of VAT, 15 of shipping and 10 of commission, so the client pays 130. The vendor earns 90 and the driver earns 15.

| Order | Vendor's wallet | Driver's wallet | Cash that the driver holds |
| --- | --- | --- | --- |
| Paid by wallet or online | +90 when it is completed | +15 | 0 |
| Cash on delivery | +90 when it is completed | +15 | +130, until an admin records a handover |
| Cash at the vendor's store, with no shipping | -25, because the vendor keeps the 115 | No driver | 0 |
| Deferred | +90 when the client repays the 115 | +15 | 0 |

The cash that a driver holds is separate from the wallet. Like the stock, it is a sum of rows and not a column: `collected` adds and `handed_over` subtracts. A driver who holds `max_debt` can't accept another cash order.

A credit is a limit that one vendor gives one client. Each deferred order takes its part of the limit, and repaying gives it back. The client repays only completed orders, because an open one can still be cancelled.

### Refunds

A cancelled order or a returned item gives money back to the client's wallet through `PaymentService::refund`. It never gives more than `paid_amount` minus `refund_amount`, so cancelling a cash order that nobody paid gives back nothing. Cancelling a deferred order gives back the shipping and takes the rest off the credit.

### Making a model payable

Implement `Payable` on the model:

```php
class Booking extends Model implements Payable
{
    public function payableAmount(): float
    {
        return (float) $this->price;
    }

    public function payer(): User
    {
        return $this->client;
    }

    public function onPaid(Payment $payment): void
    {
        $this->update(['status' => 'booked']);
    }

    public function onPaymentFailed(Payment $payment, string $reason): void
    {
        $this->update(['status' => 'cancelled']);
    }
}
```

Create the payment with the model, and start it after the transaction ends:

```php
$payment = DB::transaction(function () use ($data, $payments) {
    $booking = Booking::create($data);

    return $payments->create($booking, PaymentMethod::WALLET);
});

$result = $payments->start($payment);
```

`$result` tells you if it is paid, waiting or failed, and `$result->reason` has a translated text for the user. If two requests can pay for the same record, check it again under a lock in `onPaid` and throw an exception, as `Subscription` does. The second payment then fails and takes no money.

### Adding a payment gateway

Write a class that implements `IPaymentStrategy` and return it from `PaymentFactory`:

- `start` calls the gateway and returns `PaymentResult::waiting($link)`. It runs outside a transaction, so a slow gateway doesn't hold any locks.
- `collect` stays empty, because the gateway has the money.
- The webhook calls `PaymentService::confirm` or `PaymentService::fail`. A webhook that is sent twice is safe.

The order endpoint returns no data today, so it also has to return the link. Orders that are never paid need a job that fails them after a while, or their stock stays reserved.

### Why payments are built this way

- A payable model and a payment method don't know about each other. A new one of either kind works with all of the other.
- Forgetting a step is loud. A model that is not `Payable` is refused before any money moves.
- Two requests at the same moment can't spend the same balance, buy the last unit twice or pay for one subscription twice. Each one locks the row it changes and reads it again.
- A failed payment leaves a trace. It is saved before the money is asked for, so it doesn't disappear with a transaction that is rolled back.
- A vendor earns the same with every method, because all of them use the `vendor_payout` that was saved with the order.

The costs are these:

- Clients who order the same product wait for each other for a moment, because the product is locked while the order is saved.
- The shipping price trusts the `distance` that the app sends. A changed request can lower it. Without a distance the server measures a straight line.
- A vendor's wallet can go below zero after a cash order at the store. The next payout covers it, and the vendor can't withdraw until then.
- After a repayment the vendor is paid by a queued job. It tries five times, and after that it waits in `failed_jobs`.
- SQLite ignores row locks, so the test suite can't show that two requests at the same moment are safe. Try such a change on MySQL.

### Where to find the payment code

| What | File |
| --- | --- |
| Creating, starting, confirming, failing and refunding | [`app/Services/General/PaymentService.php`](app/Services/General/PaymentService.php) |
| What a payable model has to have | [`app/Strategy/Payment/Payable.php`](app/Strategy/Payment/Payable.php) |
| The payment methods and their answers | [`app/Strategy/Payment`](app/Strategy/Payment) |
| Choosing the class for a method | [`app/Context/Payment/PaymentFactory.php`](app/Context/Payment/PaymentFactory.php) |
| Saving an order and starting its payment | [`app/Services/General/OrderService.php`](app/Services/General/OrderService.php) |
| New and renewed subscriptions | [`app/Services/General/SubscriptionService.php`](app/Services/General/SubscriptionService.php) |
| Credit, repayments and cancelled deferred orders | [`app/Services/General/DeferredPaymentService.php`](app/Services/General/DeferredPaymentService.php) |
| Cash that drivers hold | [`app/Services/General/DriverCashService.php`](app/Services/General/DriverCashService.php) |
| Wallet balances and their locks | [`app/Services/General/WalletService.php`](app/Services/General/WalletService.php) |
| Paying the vendor of a completed order | [`app/States/Order/SubOrder/CompletedState.php`](app/States/Order/SubOrder/CompletedState.php) |
| Paying the vendor after a repayment | [`app/Listeners/AddVendorWalletOnCreditPaid.php`](app/Listeners/AddVendorWalletOnCreditPaid.php) |
| The shipping price and the distance | [`app/Services/General/ShippingService.php`](app/Services/General/ShippingService.php), [`app/Services/General/DistanceService.php`](app/Services/General/DistanceService.php) |
| What is done and what is still open | [`docs/payment-tasks.md`](docs/payment-tasks.md) |
| Tests | [`tests/Feature/PaymentServiceTest.php`](tests/Feature/PaymentServiceTest.php), [`tests/Feature/DriverCashTest.php`](tests/Feature/DriverCashTest.php), [`tests/Feature/DeferredPaymentTest.php`](tests/Feature/DeferredPaymentTest.php), [`tests/Feature/RefundTest.php`](tests/Feature/RefundTest.php) |

## Running it with Docker

You need Docker with Compose 2.32 or newer. PHP, Node, MySQL and Redis all run in containers. The first build compiles the PHP extensions, so it takes several minutes. Later builds use the cache.

### Development

```bash
cp .env.example .env
docker compose up -d --build
```

The API is then at `http://localhost:8080/api`. On the first start the `app` container installs the Composer packages, fills in `APP_KEY` and `JWT_SECRET` if they are empty, and runs the migrations.

The database starts empty. To add the sample data:

```bash
docker compose exec app php artisan db:seed
```

Your folder is mounted into the containers, so code changes show up without a rebuild. Commands you will use often:

| To | Run |
| --- | --- |
| Open a shell with PHP, Composer and Node | `docker compose exec workspace bash` |
| Follow the logs | `docker compose logs -f app queue` |
| Install packages after `composer.lock` changes | `docker compose restart app` |
| Stop everything and keep the data | `docker compose down` |
| Stop everything and delete the database | `docker compose down -v` |

MySQL is open to your machine on port 33060, with `laravel` as the database and the user, and `secret` as the password. To use other ports, set `APP_PORT` and `FORWARD_DB_PORT` in `.env`. On Linux, add `UID` and `GID` there too if yours are not 1000.

Run the tests with:

```bash
docker compose exec app php artisan test
```

They use SQLite in memory, so the development database stays as it is. `phpunit.xml` sets this.

### Production

1. Copy `.env.production.example` to `.env.production` and fill in the empty values. Git ignores this file.
2. Create `APP_KEY` with the first command and `JWT_SECRET` with the second:

   ```bash
   docker run --rm php:8.4-cli php -r "echo 'base64:'.base64_encode(random_bytes(32));"
   docker run --rm php:8.4-cli php -r "echo bin2hex(random_bytes(32));"
   ```

3. Put the Firebase service account file at `storage/app/firebase.json`, or set `FIREBASE_CREDENTIALS_FILE` to where it is. On Linux, user id 33 (`www-data`) has to be able to read it.
4. Start the stack. Run the same command again to deploy a new version:

   ```bash
   docker compose --env-file .env.production -f compose.prod.yaml up -d --build
   ```

nginx listens on plain HTTP, on the port in `HTTP_PORT`. Put a load balancer or a reverse proxy with TLS in front of it. Don't run the seeders here, because they create an admin with a known password.

## Docker architecture

Every request comes in through nginx. It serves the uploads and the files in `public` itself, sends PHP requests to `app` and passes `/socket.io/` to `socket`. In production it is the only service with an open port.

```mermaid
flowchart LR
    clients([Clients]) -->|HTTP| nginx
    nginx -->|FastCGI| app["app<br>PHP-FPM"]
    nginx -->|"/socket.io/"| socket["socket<br>Node"]
    app --> mysql[("mysql")]
    app --> redis[("redis")]
    queue["queue<br>artisan worker"] --> mysql
    queue --> redis
    scheduler["scheduler<br>artisan schedule:work"] --> mysql
    scheduler --> redis
    redis -->|socket-channel| socket
```

| Service | What it does |
| --- | --- |
| `nginx` | Takes every request. It accepts uploads up to 100 MB. |
| `app` | Runs the Laravel API on PHP-FPM. |
| `queue` | Works through the `default` and `imports` queues. Notifications, Excel imports and the vendor's money after a repayment run here. |
| `scheduler` | Runs the scheduled commands, such as writing off expired batches at midnight. |
| `socket` | Sends live events to clients. Laravel publishes them on the Redis channel `socket-channel`. |
| `mysql` | Holds the data, and the queued jobs too. |
| `redis` | Holds the cache and unfinished driver registrations, and carries events to `socket`. |
| `migrate` | Production only. Runs the migrations and exits. `app`, `queue` and `scheduler` wait for it, so they don't start if a migration fails. |
| `workspace` | Development only. A shell for Composer, Artisan and npm. |

### How the images are built

The PHP images share one base, so PHP and its extensions are the same everywhere:

```mermaid
flowchart LR
    common["common<br>PHP 8.4, extensions, ffmpeg, Composer"] --> dev["development<br>adds Xdebug"]
    common --> workspace["workspace<br>adds Node"]
    common --> prod["production<br>adds the code and OPcache settings"]
```

Compose builds the base first, as the service `common-php`. That container exits right away, which is expected.

| | Development | Production |
| --- | --- | --- |
| Compose file | `compose.yaml` | `compose.prod.yaml` |
| Code | Mounted from your folder | Copied into the image |
| Settings | `.env`, with the database and Redis hosts set by Compose | `.env.production` |
| Composer packages | All of them, in a volume | Without the dev packages, in the image |
| Migrations | `app` runs them on every start | `migrate` runs them once per deploy |
| Queue worker | `queue:listen`, which picks up code changes | `queue:work`, restarted every hour or 500 jobs |
| Laravel log | `storage/logs/laravel.log` | `docker compose logs` |

Secrets never go into an image. `.dockerignore` leaves out the `.env` files, `firebase.json`, the logs and the uploads, and the containers get what they need when they start. In production the uploads are in the `storage` volume and the database is in the `mysql` volume, so both survive a deploy.

### Where the Docker files are

| What | File |
| --- | --- |
| Shared PHP base and upload limits | [`.docker/common/php-fpm`](.docker/common/php-fpm) |
| Socket server image | [`.docker/common/socketio`](.docker/common/socketio) |
| Development images and nginx config | [`.docker/development`](.docker/development) |
| Production images and nginx config | [`.docker/production`](.docker/production) |
| Image for the GitLab tests | [`Dockerfile.ci`](Dockerfile.ci) |

`composer.lock` needs PHP 8.4. When you change the PHP version, change it in `.docker/common/php-fpm/Dockerfile`, `Dockerfile.ci` and `.github/workflows/tests.yml` together.
