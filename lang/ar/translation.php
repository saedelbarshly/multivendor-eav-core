<?php

return [
    'enums' => [

        // OrderStatus
        'pending'          => 'قيد الانتظار',
        'accepted'         => 'مقبول',
        'processing'       => 'قيد المعالجة',
        'shipped'          => 'تم الشحن',
        'delivered'        => 'تم التسليم',
        'cancelled'        => 'ملغي',
        'received'         => 'تم الاستلام',
        'preparing'        => 'قيد التحضير',
        'in_warehouse'     => 'في المستودع',
        'in_the_way'       => 'في الطريق',
        'out_for_delivery' => 'خرج للتسليم',
        'completed'        => 'مكتمل',
        'failed'           => 'فشل',
        'returned'         => 'مرتجع',
        'exchanged'        => 'مستبدل',
        'rejected'         => 'مرفوض',
        'picked'           => 'تم الاستلام',
        'approved'         => 'تم الموافقة',
        'overdue'          => 'متأخر',

        // UserType
        'admin'            => 'مدير النظام',
        'vendor'           => 'بائع',
        'client'           => 'عميل',
        'guest'            => 'زائر',

        // WalletTransactionType
        'deposit'             => 'إيداع',
        'withdrawal'          => 'سحب',
        'withdrawal_request'  => 'طلب سحب',
        'refund'              => 'استرداد',
        'discount'            => 'خصم',
        'tax'                 => 'ضريبة',
        'manual'              => 'يدوي',
        'scheduled'           => 'مجدول',
        'transferred'         => 'محول',
        'credit_payment'      => 'دفع ائتمان',
        'cash_settlement'     => 'تسوية نقدية',

        // PaymentMethod
        'online'   => 'دفع إلكتروني',
        'cod'      => 'الدفع عند الاستلام',
        'wallet'   => 'المحفظة',
        'deferred' => 'الدفع الآجل',

        // PaymentStatus
        'paid'            => 'مدفوع',
        'not_paid'        => 'غير مدفوع',
        'partially_paid'  => 'مدفوع جزئياً',

        // DriverCashType
        'collected'       => 'تم التحصيل',
        'handed_over'     => 'تم التوريد',

        // ProductType
        'simple'   => 'منتج بسيط',
        'variant'  => 'منتج متعدد الخيارات',

        // SubscriptionStatus
        'active'   => 'نشط',
        'expired'  => 'منتهي',
        'frozen'   => 'موقوف',

        // ClientCreditStatus
        'waiting_paid' => 'في انتظار الدفع',

        // PriorityType
        'low'     => 'منخفضة',
        'medium'  => 'متوسطة',
        'high'    => 'عالية',
        'urgent'  => 'عاجلة',

        // InventoryType
        'in'      => 'إدخال',
        'sale'    => 'بيع',
        'return'  => 'مرتجع',
        'damage'  => 'تالف',

        // PageType
        'privacy' => 'سياسة الخصوصية',
        'about'   => 'من نحن',
        'terms'   => 'الشروط والأحكام',
        'contact' => 'اتصل بنا',

        // ContactStatus
        'open'     => 'مفتوحة',
        'closed'   => 'مغلقة',
        'reopened' => 'أعيد فتحها',

        // ContactType
        'ticket'   => 'تذكرة',
        'order'    => 'طلب',
        'payment'  => 'دفع',
        'account'  => 'حساب',
        'offer'    => 'عرض',
        'other'    => 'أخرى',
        'contact'  => 'رسالة تواصل',


        // CouponType
        'percentage' => 'نسبة مئوية',
        'fixed'      => 'مبلغ ثابت',

        // ChannelType
        'all'          => 'الكل',
        'email'        => 'البريد الإلكتروني',
        'notification' => 'إشعار',
        'sms'          => 'رسالة نصية',

        // ClientType
        'premium' => 'مميز',
        'normal'  => 'عادي',

        // DeliveryType
        'platform' => 'توصيل المنصة',
        'merchant' => 'توصيل التاجر',

        // BillingType
        'commission'   => 'عمولة',
        'subscription' => 'اشتراك',

        // UnitType
        'kg'           => 'كيلوجرام',
        'meter'        => 'متر',
        'piece'        => 'قطعة',
        'packet'       => 'باكيت',
        'ton'          => 'طن',

        // DeliveryMethod
        'delivery'     => 'توصيل',
        'receive'      => 'إستلام من الفرع',

        // ReturnMode
        'same'         => 'نفس المنتج',
        'replacement'  => 'استبدال',

        // ReturnType
        'exchange'     => 'استبدال',

        // SubscriptionType
        'monthly'      => 'شهري',

        // CouponApplyOn
        'general'      => 'عام',
        'category'     => 'فئة',
        'brand'        => 'علامة تجارية',
        'first_order'  => 'الطلب الأول',

        // BankVerificationStatus
        'verified'     => 'موثق',

        // UserStatus
        'accepted'     => 'مقبول',

        // WithdrawalStatus & DeferredInvoiceStatus & ProfileUpdateRequestStatus
        // (already covered by common translations above)

        // InventoryType (additional)
        'expired'      => 'منتهي الصلاحية',

        // CouponType (additional)
        'free_shipping' => 'شحن مجاني',

        // ContactType (additional)
        'complaint'    => 'شكوى',

        // UserType (additional)
        'driver'       => 'سائق',
        'platform'     => 'المنصة',
    ],

    'permissions' => [
        'cities'                => 'المدن',
        'countries'             => 'الدول',
        'settings'              => 'الإعدادات',
        'notifications'         => 'الإشعارات',
        'sender-notifications'  => 'إرسال الإشعارات',
        'services'              => 'الخدمات',
        'categories'            => 'الفئات',
        'pages'                 => 'الصفحات',
        'faqs'                  => 'الأسئلة الشائعة',
        'clients'               => 'العملاء',
        'drivers'               => 'السائقون',
        'companies'             => 'الشركات',
        'orders'                => 'الطلبات',
        'payments'              => 'المدفوعات',
        'sliders'               => 'السلايدر',
        'brands'                => 'العلامات التجارية',
        'products'              => 'المنتجات',
        'supervisors'           => 'المشرفون',
        'vendors'               => 'البائعين',
        'roles'                 => 'الأدوار والصلاحيات',
        'contacts'              => 'رسائل التواصل و الشكاوى',
        'coupons'               => 'الكوبونات',
        'offers'                => 'العروض',
        'packages'              => 'الباقات',
        'features'              => 'الميزات',
        'variants'              => 'المتغيرات',
        'activities'            => 'الأنشطة',
        'withdrawals'           => 'طلبات السحب',
        'wallets'               => 'المحافظ المالية',
        'ratings'               => 'التقييمات',
        'returns'               => 'المرتجعات',
        'home'                  => 'الرئيسية',
    ],

    'messages' => [
        'order_cancelled_by' => 'تم الإلغاء في :date من جهة :who',
        'cancel_by_client'  => 'العميل',
        'cancel_by_driver'  => 'السائق',
        'cancel_by_company' => 'الشركة',
    ],
];
