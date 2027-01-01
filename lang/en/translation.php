<?php

return [
    'enums' => [
        // OrderStatus
        'pending'                       => 'Pending',
        'accepted'                      => 'Accepted',
        'processing'                    => 'Processing',
        'shipped'                       => 'Shipped',
        'delivered'                     => 'Delivered',
        'cancelled'                     => 'Cancelled',
        'received'                      => 'Received',
        'preparing'                     => 'Preparing',
        'in_warehouse'                  => 'In Warehouse',
        'in_the_way'                    => 'In The Way',
        'out_for_delivery'              => 'Out for Delivery',
        'completed'                     => 'Completed',
        'failed'                        => 'Failed',
        'returned'                      => 'Returned',
        'exchanged'                     => 'Exchanged',
        'rejected'                      => 'Rejected',
        'picked'                        => 'Picked',
        'approved'                      => 'Approved',
        'overdue'                       => 'Overdue',

        // UserType
        'admin'                         => 'Admin',
        'vendor'                        => 'Vendor',
        'client'                        => 'Client',
        'guest'                         => 'Guest',

        // WalletTransactionType
        'deposit'                       => 'Deposit',
        'withdrawal'                    => 'Withdrawal',
        'withdrawal_request'            => 'Withdrawal Request',
        'refund'                        => 'Refund',
        'discount'                      => 'Discount',
        'tax'                           => 'Tax',
        'manual'                        => 'Manual',
        'scheduled'                     => 'Scheduled',
        'transferred'                   => 'Transferred',
        'credit_payment'                => 'Credit Payment',
        'cash_settlement'               => 'Cash settlement',

        // PaymentMethod
        'online'                        => 'Online',
        'cod'                           => 'Cash on Delivery',
        'wallet'                        => 'Wallet',
        'deferred'                      => 'Deferred Payment',

        // PaymentStatus
        'paid'                          => 'Paid',
        'not_paid'                      => 'Not Paid',
        'partially_paid'                => 'Partially Paid',

        // DriverCashType
        'collected'                     => 'Collected',
        'handed_over'                   => 'Handed over',

        // ProductType
        'simple'                        => 'Simple',
        'variant'                       => 'Variant',

        // SubscriptionStatus
        'active'                        => 'Active',
        'expired'                       => 'Expired',
        'frozen'                        => 'Frozen',

        // ClientCreditStatus
        'waiting_paid'                  => 'Waiting for Payment',

        // PriorityType
        'low'                           => 'Low',
        'medium'                        => 'Medium',
        'high'                          => 'High',
        'urgent'                        => 'Urgent',

        // InventoryType
        'in'                            => 'In',
        'sale'                          => 'Sale',
        'return'                        => 'Return',
        'damage'                        => 'Damage',
        // 'expired' is duplicate of SubscriptionStatus but context matters less here as keys are unique strings

        // PageType
        'privacy'                       => 'Privacy Policy',
        'about'                         => 'About Us',
        'terms'                         => 'Terms & Conditions',
        'contact'                       => 'Contact Us',

        // ContacStatus
        'open'                          => 'Open',
        'closed'                        => 'Closed',
        'reopened'                      => 'Reopened',

        // ContactType
        'ticket'                        => 'Ticket',
        'order'                         => 'Order',
        'payment'                       => 'Payment',
        'account'                       => 'Account',
        'offer'                         => 'Offer',
        'other'                         => 'Other',
        'contact'                       => 'Contact Us Message',

        // CouponType
        'percentage'                    => 'Percentage',
        'fixed'                         => 'Fixed Amount',

        // ChannelType
        'all'                           => 'All',
        'email'                         => 'Email',
        'notification'                  => 'Notification',
        'sms'                           => 'SMS',

        // ClientType
        'premium'                       => 'Premium',
        'normal'                        => 'Normal',

        // DeliveryType
        'platform'                      => 'Platform Delivery',
        'merchant'                      => 'Merchant Delivery',

        // DeliveryMethod
        'delivery'                      => 'Delivery',
        'receive'                       => 'Pick up from Branch',

        // BillingType
        'commission'                    => 'Commission',
        'subscription'                  => 'Subscription',

        // UnitType
        'kg'                            => 'Kilogram',
        'meter'                         => 'Meter',
        'piece'                         => 'Piece',
        'packet'                        => 'Packet',
        'ton'                           => 'Ton',

    ],
    'permissions' => [
        'cities'                => 'Cities',
        'countries'             => 'Countries',
        'settings'              => 'Setting',
        'notifications'         => 'Notifications',
        'sender-notifications'  => 'Send Notifications',
        'services'              => 'Services',
        'categories'            => 'Categories',
        'pages'                 => 'Pages',
        'faqs'                  => 'FAQs',
        'clients'               => 'Clients',
        'drivers'               => 'Drivers',
        'companies'             => 'Companies',
        'orders'                => 'Orders',
        'payments'              => 'Payments',
        'sliders'               => 'Sliders',
        'brands'                => 'Brands',
        'products'              => 'Products',
        'supervisors'           => 'Supervisors',
        'vendors'               => 'Vendors',
        'roles'                 => 'Roles & Permissions',
        'contacts'              => 'Contact Messages & Tickets',
        'coupons'               => 'Coupons',
        'offers'                => 'Offers',
        'packages'              => 'Packages',
        'features'              => 'Features',
        'variants'              => 'Variants',
        'activities'            => 'Activities',
        'withdrawals'           => 'Withdrawals',
        'wallets'               => 'Wallets',
        'ratings'               => 'Ratings',
        'returns'               => 'Returns',
        'home'                  => 'Home',

    ],

];
