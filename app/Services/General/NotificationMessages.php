<?php

namespace App\Services\General;

use App\Enums\ContactType;
use App\Enums\DeferredInvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\ProfileUpdateRequestStatus;
use App\Enums\ReturnStatus;
use App\Enums\WalletTransactionType;
use App\Enums\WithdrawalStatus;

class NotificationMessages
{
    // order message for Admin
    public static function adminNewOrder($order)
    {
        return [
            'title'       => 'New order received',
            //__('New order received')

            'body'        => 'A new order is waiting to be processed.',
            //__('A new order is waiting to be processed.')

            'notify_type' => 'order',
            'notify_id'   => $order->id,
            'icon'        => $order->client?->avatar,
            'params'      => [],
        ];
    }
    public static function adminProcessSubOrder($order)
    {
        return [
            'title'       => 'Sub-order processed',
            //__('Sub-order processed')

            'body'        => 'The sub-order has been processed by :vendor.',
            //__('The sub-order has been processed by :vendor.')

            'notify_type' => 'order',
            'notify_id'   => $order->id,
            'icon'        => $order->vendor?->merchant?->logo,
            'params'      => [
                'vendor' => $order->vendor?->merchant?->name
                    ?? $order->vendor?->name
            ],
        ];
    }
    public static function adminCancelSubOrder($order)
    {
        return [
            'title'       => 'Sub-order cancelled',
            //__('Sub-order cancelled')

            'body'        => 'The sub-order was cancelled by :vendor.',
            //__('The sub-order was cancelled by :vendor.')

            'notify_type' => 'order',
            'notify_id'   => $order->id,
            'icon'        => $order->vendor?->merchant?->logo,
            'params'      => [
                'vendor' => $order->vendor?->merchant?->name
                    ?? $order->vendor?->name
            ],
        ];
    }

    public static function adminOrderDelivered($order)
    {
        return [
            'title'       => 'Order delivered',
            //__('Order delivered')

            'body'        => 'Order has been successfully delivered to the customer.',
            //__('Order has been successfully delivered to the customer.')

            'notify_type' => 'order',
            'notify_id'   => $order->id,
            'icon'        => $order->vendor?->merchant?->logo,
            'params'      => [],
        ];
    }

    public static function adminOrderCompleted($orderGroup)
    {
        return [
            'title'       => 'Order completed',
            //__('Order completed')

            'body'        => 'Order has been completed successfully.',
            //__('Order has been completed successfully.')

            'notify_type' => 'order',
            'notify_id'   => $orderGroup->id,
            'icon'        => getNotificationIcon('complete.png'),
            'params'      => [],
        ];
    }

    // order message for driver
    public static function driverProcessSubOrder($order)
    {
        return [
            'title'       => 'Order is being processed',
            //__('Order is being processed')

            'body'        => 'The vendor is preparing the order. Get ready for pickup!',
            //__('The vendor is preparing the order. Get ready for pickup!')

            'notify_type' => 'order',
            'notify_id'   => $order->orderGroup->id,
            'icon'        => getNotificationIcon('accept.png'),
            'params'      => [],
        ];
    }

    public static function driverOrderDelivered($order)
    {
        return [
            'title'       => 'Order delivered',
            //__('Order delivered')

            'body'        => 'You have successfully delivered the order. Great job!',
            //__('You have successfully delivered the order. Great job!')

            'notify_type' => 'order',
            'notify_id'   => $order->orderGroup->id,
            'icon'        => getNotificationIcon('complete.png'),
            'params'      => [],
        ];
    }

    // order message for vendor
    public static function vendorNewOrder($order)
    {
        return [
            'title'       => 'New order received',
            //__('New order received')

            'body'        => 'You have a new order that needs to be processed.',
            //__('You have a new order that needs to be processed.')

            'notify_type' => 'order',
            'notify_id'   => $order->id,
            'icon'        => getNotificationIcon('new-order.png'),
            'params'      => [],
        ];
    }

    public static function vendorCancelSubOrder($order)
    {
        return [
            'title'       => 'Order :number cancelled',
            //__('Order :number cancelled')

            'body'        => 'This order has been cancelled.',
            //__('This order has been cancelled.')

            'notify_type' => 'order',
            'notify_id'   => $order->id,
            'icon'        => getNotificationIcon('cancelled.png'),
            'params'      => [
                'number' => $order->orderGroup?->number,
            ],
        ];
    }


    public static function vendorOrderDelivered($order)
    {
        return [
            'title'       => 'Order delivered',
            //__('Order delivered')

            'body'        => 'Your order has been successfully delivered to the customer.',
            //__('Your order has been successfully delivered to the customer.')

            'notify_type' => 'order',
            'notify_id'   => $order->id,
            'icon'        => getNotificationIcon('complete.png'),
            'params'      => [],
        ];
    }

    public static function vendorCompletedOrder($order)
    {
        return [
            'title'       => 'Order completed',
            //__('Order completed')

            'body'        => 'The order is completed and your profit has been added to your wallet.',
            //__('The order is completed and your profit has been added to your wallet.')

            'notify_type' => 'order',
            'notify_id'   => $order->id,
            'icon'        => getNotificationIcon('complete.png'),
            'params'      => [],
        ];
    }

    // order message for client
    public static function clientOrderDelivered($order)
    {
        return [
            'title'       => 'Order :number delivered',
            //__('Order :number delivered')

            'body'        => 'Your order has been delivered successfully. Enjoy your purchase!',
            //__('Your order has been delivered successfully. Enjoy your purchase!')

            'notify_type' => 'order',
            'notify_id'   => $order->orderGroup->id,
            'icon'        => getNotificationIcon('complete.png'),
            'params'      => ['number' => $order->orderGroup->number],
        ];
    }

    public static function clientCancelSubOrder($order)
    {
        $data = [
            'title'       => 'Sorry, Some products are not available in order :number', //__('Sorry, Some products are not available in order :number')
            'body'        => 'Some products are not available, the amount was refunded to your wallet', //__('Some products are not available, the amount was refunded to your wallet')
            'notify_type' => 'order',
            'notify_id'   => $order->orderGroup->id,
            'icon'        => getNotificationIcon('cancelled.png'),
            'params'      => ['number' => $order->orderGroup->number],
        ];
        return $data;
    }

    public static function clientOrderStatus($order)
    {
        $message = match ($order->status) {

            OrderStatus::CANCELLED => [
                'title' => 'Order :number was cancelled',
                //__('Order :number was cancelled')

                'body'  => 'Your payment has been refunded to your wallet.',
                //__('Your payment has been refunded to your wallet.')
                'icon'  => getNotificationIcon('cancelled.png'),
            ],

            OrderStatus::PROCESSING => [
                'title' => 'Order :number is being prepared',
                //__('Order :number is being prepared')

                'body'  => 'We are currently preparing your order.',
                //__('We are currently preparing your order.')
                'icon'  => getNotificationIcon('accept.png'),
            ],

               OrderStatus::ACCEPTED => [
                'title' => 'Order :number accepted by driver',
                //__('Order :number accepted by driver')

                'body'  => 'Great news! A driver has accepted your order and will pick it up soon.',
                //__('Great news! A driver has accepted your order and will pick it up soon.')
                'icon'  => getNotificationIcon('accept.png'),
            ],

            OrderStatus::IN_THE_WAY => [
                'title' => 'Order :number is on the way',
                //__('Order :number is on the way')

                'body'  => 'Your driver is on the way to deliver your order. Get ready!',
                //__('Your driver is on the way to deliver your order. Get ready!')
                'icon'  => getNotificationIcon('shipped.png'),
            ],

            OrderStatus::RECEIVED => [
                'title' => 'Order :number received',
                //__('Order :number received')

                'body'  => 'We have received your order successfully.',
                //__('We have received your order successfully.')
                'icon'  => getNotificationIcon('complete.png'),
            ],

            OrderStatus::IN_WAREHOUSE => [
                'title' => 'Order :number is in our warehouse',
                //__('Order :number is in our warehouse')

                'body'  => 'Your order is ready for the next shipping step.',
                //__('Your order is ready for the next shipping step.')
                'icon'  => getNotificationIcon('default.png'),
            ],

            OrderStatus::SHIPPED => [
                'title' => 'Order :number has been shipped',
                //__('Order :number has been shipped')

                'body'  => 'Your order is on its way to you.',
                //__('Your order is on its way to you.')
                'icon'  => getNotificationIcon('shipped.png'),
            ],

            OrderStatus::DELIVERED => [
                'title' => 'Order :number delivered',
                //__('Order :number delivered')

                'body'  => 'Your order has been delivered. Enjoy!',
                //__('Your order has been delivered. Enjoy!')
                'icon'  => getNotificationIcon('complete.png'),
            ],

            default => [
                'title' => 'Order :number update',
                //__('Order :number update')

                'body'  => 'Your order status has been updated.',
                //__('Your order status has been updated.')
                'icon'  => getNotificationIcon('default.png'),
            ],
        };

        return array_merge($message, [
            'notify_type' => 'order',
            'notify_id'   => $order->id,
            'status'      => $order->status,
            'params'      => ['number' => $order->number],
        ]);
    }


    // return orders
    public static function vendorReturnOrder($returnOrder)
    {
        $message = match ($returnOrder->status) {

            ReturnStatus::PENDING => [
                'title' => 'New return request :number',
                //__('New return request :number')

                'body'  => 'New return request need to handle',
                //__('New return request need to handle')
            ],

            default => [
                'title' => 'Return request :number update',
                //__('Return request :number update')

                'body'  => 'Your return request status has been updated.',
                //__('Your return request status has been updated.')
            ],
        };

        return array_merge($message, [
            'notify_type' => 'return-order',
            'notify_id'   => $returnOrder->id,
            'status'      => $returnOrder->status,
            'icon'        => getNotificationIcon('default.png'),
            'params'      => ['number' => $returnOrder->number],
        ]);
    }

    // return order
    public static function clientReturnOrder($returnOrder)
    {
        $message = match ($returnOrder->status) {

            ReturnStatus::APPROVED => [
                'title' => 'Return request :number approved',
                //__('Return request :number approved')

                'body'  => 'Your return request has been approved.',
                //__('Your return request has been approved.')
                'icon'  => getNotificationIcon('accept.png'),
            ],

            ReturnStatus::REJECTED => [
                'title' => 'Return request :number rejected',
                //__('Return request :number rejected')
                'body'  => $returnOrder->vendor_note,
                'icon'  => getNotificationIcon('cancelled.png'),
            ],

            ReturnStatus::PICKED => [
                'title' => 'Return request :number picked',
                //__('Return request :number picked')

                'body'  => 'Your return request has been picked.',
                //__('Your return request has been picked.')
                'icon'  => getNotificationIcon('shipped.png'),
            ],


            ReturnStatus::DELIVERED => [
                'title' => 'Return request :number delivered',
                //__('Return request :number delivered')

                'body'  => 'Your return request has been delivered.',
                //__('Your return request has been delivered.')
                'icon'  => getNotificationIcon('complete.png'),
            ],

            default => [
                'title' => 'Return request :number update',
                //__('Return request :number update')

                'body'  => 'Your return request status has been updated.',
                //__('Your return request status has been updated.')
                'icon'  => getNotificationIcon('default.png'),
            ],
        };

        return array_merge($message, [
            'notify_type' => 'return-order',
            'notify_id'   => $returnOrder->id,
            'status'      => $returnOrder->status,
            'params'      => ['number' => $returnOrder->number],
        ]);
    }

    public static function adminReturnOrder($returnOrder)
    {
        $message = match ($returnOrder->status) {

            ReturnStatus::APPROVED => [
                'title' => 'Return request :number approved',
                //__('Return request :number approved')

                'body'  => 'A return request has been approved. Please proceed with the return process.',
                //__('A return request has been approved. Please proceed with the return process.')
            ],

            ReturnStatus::REJECTED => [
                'title' => 'Return request :number rejected',
                //__('Return request :number rejected')

                'body'  => $returnOrder->vendor_note,
            ],
            default => [
                'title' => 'Return request :number update',
                //__('Return request :number update')

                'body'  => 'Your return request status has been updated.',
                //__('Your return request status has been updated.')
            ],
        };

        return array_merge($message, [
            'notify_type' => 'return-order',
            'notify_id'   => $returnOrder->id,
            'status'      => $returnOrder->status,
            'icon'        => $returnOrder->user?->avatar,
            'params'      => ['number' => $returnOrder->number],
        ]);
    }

    public static function adminWithdrawalRequest($withdrawal)
    {
        $data = [
            'title' => 'New withdrawal request',
            //__('Withdrawal request pending')
            'body'  => 'A withdrawal request has been submitted. Please review and approve or reject it.',
            //__('A withdrawal request has been submitted. Please review and approve or reject it.')
        ];
        return array_merge($data, [
            'notify_type' => 'withdrawal',
            'notify_id'   => $withdrawal->id,
            'icon'        => $withdrawal->user?->profile?->logo,
            'params'      => ['number' => $withdrawal->number],
        ]);
    }

    public static function vendorWithdrawalRequest($withdrawal)
    {
        $message = match ($withdrawal->status) {
            WithdrawalStatus::APPROVED => [
                'title' => 'Withdrawal request approved',
                //__('Withdrawal request approved')
                'body'  => 'Your withdrawal request has been approved.',
                //__('Your withdrawal request has been approved.')
                'icon'  => getNotificationIcon('accept.png'),
            ],
            WithdrawalStatus::REJECTED => [
                'title' => 'Withdrawal request rejected',
                //__('Withdrawal request rejected')
                'body'  => $withdrawal->admin_note,
                //__('Your withdrawal request has been rejected.')
                'icon'  => getNotificationIcon('transaction-failed.png'),
            ],
            default => [
                'title' => 'Withdrawal request update',
                //__('Withdrawal request update')
                'body'  => 'Your withdrawal request status has been updated.',
                //__('Your withdrawal request status has been updated.')
                'icon'  => getNotificationIcon('default.png'),
            ],
        };
        return array_merge($message, [
            'notify_type' => 'withdrawal',
            'notify_id'   => $withdrawal->id,
            'params'      => ['number' => $withdrawal->number],
        ]);
    }

    public static function contact($contact): array
    {
        $message = match ($contact->type) {
            ContactType::CONTACT => [
                'title' => 'New contact message', // __('New contact message')
                'body'  => $contact->message,
                'notify_type' => 'contact',
            ],
            ContactType::TICKET => [
                'title' => 'New ticket message', // __('New ticket message')
                'body'  => $contact->message,
                'notify_type' => 'ticket',
            ],

            ContactType::COMPLAINT => [
                'title' => 'New complaint message', // __('New complaint message')
                'body'  => $contact->message,
                'notify_type' => 'complaint',
            ],
            default => [
                'title' => 'New contact message',
                'body'  => $contact->message,
                'notify_type' => 'contact',
            ],
        };

        return array_merge($message, [
            'notify_id'   => $contact->id,
            'icon'        => getNotificationIcon('default.png'),
            'params'      => [],
        ]);
    }

    public static function reply($reply)
    {
        $data = [
            'title'       => 'New reply on ticket', // __('New reply on ticket')
            'body'        => $reply->reply,
            'notify_type' => 'reply',
            'notify_id'   => $reply->contact_id,
            'icon'        => getNotificationIcon('default.png'),
            'params'      => [],
        ];
        return $data;
    }

    public static function productsImport()
    {
        $data = [
            'title'       => 'Products Import', // __('Products Import')
            'body'        => 'Products imported successfully', // __('Products imported successfully')
            'notify_type' => 'product',
            'notify_id'   => null,
            'icon'        => getNotificationIcon('default.png'),
            'params'      => [],
        ];
        return $data;
    }


    public static function subscriptionExpiringTomorrow($subscription)
    {
        return [
            'title'       => 'Subscription expiring tomorrow',
            //__('Subscription expiring tomorrow')

            'body'        => 'Your subscription will expire tomorrow.',
            //__('Your subscription will expire tomorrow.')

            'notify_type' => 'subscription',
            'notify_id'   => $subscription->id,
            'icon'        => getNotificationIcon('default.png'),
            'params'      => [],
        ];
    }

    public static function expiredSubscription($subscription)
    {
        return [
            'title'       => 'Subscription expired',
            //__('Subscription expired')

            'body'        => 'Your subscription has expired. renew now',
            //__('Your subscription has expired. renew now')

            'notify_type' => 'subscription',
            'notify_id'   => $subscription->id,
            'icon'        => getNotificationIcon('default.png'),
            'params'      => [],
        ];
    }

    public static function adminProfileUpdateRequest($profileUpdateRequest)
    {
        $message = match ($profileUpdateRequest->status) {
            ProfileUpdateRequestStatus::PENDING => [
                'title' => 'New profile update request',
                //__('New profile update request')
                'body'  => 'A vendor has submitted a profile update request.',
                //__('A vendor has submitted a profile update request.')
            ],
            ProfileUpdateRequestStatus::APPROVED => [
                'title' => 'Profile update request approved',
                //__('Profile update request approved')
                'body'  => 'A profile update request has been approved.',
                //__('A profile update request has been approved.')
            ],
            default => [
                'title' => 'Profile update request update',
                //__('Profile update request update')
                'body'  => 'A profile update request status has been updated.',
                //__('A profile update request status has been updated.')
            ],
        };

        return array_merge($message, [
            'notify_type' => 'profile-update-request',
            'notify_id'   => $profileUpdateRequest->id,
            'status'      => $profileUpdateRequest->status,
            'icon'        => $profileUpdateRequest->vendor?->merchant?->logo,
            'params'      => [],
        ]);
    }

    public static function vendorProfileUpdateRequest($profileUpdateRequest)
    {
        $message = match ($profileUpdateRequest->status) {
            ProfileUpdateRequestStatus::APPROVED => [
                'title' => 'Profile update request approved',
                //__('Profile update request approved')
                'body'  => 'Your profile update request has been approved.',
                //__('Your profile update request has been approved.')
                'icon'  => getNotificationIcon('accept.png'),
            ],
            ProfileUpdateRequestStatus::REJECTED => [
                'title' => 'Profile update request rejected',
                //__('Profile update request rejected')
                'body'  => $profileUpdateRequest->admin_note,
                'icon'  => getNotificationIcon('cancelled.png'),
            ],
            default => [
                'title' => 'Profile update request update',
                //__('Profile update request update')
                'body'  => 'Your profile update request status has been updated.',
                //__('Your profile update request status has been updated.')
                'icon'  => getNotificationIcon('default.png'),
            ],
        };

        return array_merge($message, [
            'notify_type' => 'profile-update-request',
            'notify_id'   => $profileUpdateRequest->id,
            'status'      => $profileUpdateRequest->status,
            'params'      => [],
        ]);
    }
    public static function transaction($transaction, ?WalletTransactionType $actionType = null)
    {
        $actionType ??= match (true) {
            $transaction->balance_after > $transaction->balance_before => WalletTransactionType::DEPOSIT,
            $transaction->balance_after < $transaction->balance_before => WalletTransactionType::WITHDRAWAL,
            default => $transaction->type instanceof WalletTransactionType ? $transaction->type : null,
        };

        $message = match ($actionType) {
            WalletTransactionType::DEPOSIT => [
                'title' => 'Wallet deposit completed',
                //__('Wallet deposit completed')
                'body'  => 'An amount of :amount has been added to your wallet.',
                //__('An amount of :amount has been added to your wallet.')
                'icon'  => getNotificationIcon('accept.png'),
            ],
            WalletTransactionType::WITHDRAWAL => [
                'title' => 'Wallet withdrawal completed',
                //__('Wallet withdrawal completed')
                'body'  => 'An amount of :amount has been deducted from your wallet.',
                //__('An amount of :amount has been deducted from your wallet.')
                'icon'  => getNotificationIcon('transaction-failed.png'),
            ],
            default => [
                'title' => 'Wallet transaction completed',
                //__('Wallet transaction completed')
                'body'  => 'A wallet transaction of :amount has been completed.',
                //__('A wallet transaction of :amount has been completed.')
                'icon'  => getNotificationIcon('default.png'),
            ],
        };

        return array_merge($message, [
            'notify_type' => 'wallet',
            'notify_id'   => $transaction->id,
            'params'      => [
                'amount' => number_format((float) $transaction->amount, 2),
            ],
        ]);
    }

    /**
     * Driver registration accepted notification
     */
    public static function AcceptDriver()
    {
        return [
            'title'       => 'Registration approved',
            //__('Registration approved')

            'body'        => 'Congratulations! Your driver registration has been approved. You can now start accepting orders.',
            //__('Congratulations! Your driver registration has been approved. You can now start accepting orders.')

            'notify_type' => 'driver-registration',
            'notify_id'   => null,
            'icon'        => getNotificationIcon('accept.png'),
            'params'      => [],
        ];
    }

    /**
     * Driver registration rejected notification
     */
    public static function RejectDriver()
    {
        return [
            'title'       => 'Registration rejected',
            //__('Registration rejected')

            'body'        => 'Unfortunately, your driver registration has been rejected. Please contact support for more information.',
            //__('Unfortunately, your driver registration has been rejected. Please contact support for more information.')

            'notify_type' => 'driver-registration',
            'notify_id'   => null,
            'icon'        => getNotificationIcon('cancelled.png'),
            'params'      => [],
        ];
    }


     public static function deferredInvoicesStatus($invoice)
    {
        $message = match ($invoice->status) {

            DeferredInvoiceStatus::PENDING => [
                'title' => 'New deferred invoice request',
                //__('New deferred invoice request')

                'body'  => 'A new deferred invoice request needs review',
                //__('A new deferred invoice request needs review')
            ],

            DeferredInvoiceStatus::ACCEPTED => [
                'title' => 'Deferred invoice request accepted',
                //__('Deferred invoice request accepted')

                'body'  => 'Your deferred invoice request has been accepted',
                //__('Your deferred invoice request has been accepted')
            ],

            DeferredInvoiceStatus::REJECTED => [
                'title' => 'Deferred invoice request rejected',
                //__('Deferred invoice request rejected')

                'body'  => $invoice->rejection_note,
                //__('Your deferred invoice request has been rejected.')
            ],
        };

        return array_merge($message, [
            'notify_type' => 'deferred-invoice',
            'notify_id'   => $invoice->id,
            'status'      => $invoice->status->value,
            'icon'        => getNotificationIcon('default.png'),
            'params'      => [],
        ]);
    }


    public static function expiredClientCredit($credit)
    {
        return [
            'title'       => 'Credit payment overdue',
            //__('Credit payment overdue')

            'body'        => 'Your credit of :credit_limit has expired and is now overdue. Please settle your payment.',
            //__('Your credit of :credit_limit has expired and is now overdue. Please settle your payment.')

            'notify_type' => 'deferred-invoice',
            'notify_id'   => $credit->id,
            'icon'        => getNotificationIcon('transaction-failed.png'),
            'params'      => ['credit_limit' => $credit->credit_limit],
        ];
    }

    public static function newCredit($credit)
    {
        return [
            'title'       => 'New credit added to your deferred invoice',
            //__('New credit added to your deferred invoice')

            'body'        => 'Credit of :credit_limit added successfully',
            //__('Credit of :credit_limit added successfully')

            'notify_type' =>'deferred-invoice',
            'notify_id'   => $credit->id,
            'icon'        => getNotificationIcon('default.png'),
            'params'      => ['credit_limit' => $credit->credit_limit],
        ];
    }
}
