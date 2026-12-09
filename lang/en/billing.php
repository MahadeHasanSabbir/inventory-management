<?php

return [
    'title' => 'Billing',
    'current' => 'Your plan',
    'current_badge' => 'Current',
    'usage' => 'Usage',
    'invoices' => 'Invoices',
    'no_invoices' => 'No invoices yet',
    'unlimited' => 'Unlimited',
    'yearly_price' => 'or :price a year',
    'gateway' => 'Paid through :gateway, in :currency.',
    'choose_heading' => 'Switch to :plan?',
    'cancel_confirm' => 'Your plan stays active until :date and is not renewed after that. You can resume before then.',

    'intervals' => [
        'month' => 'Monthly',
        'year' => 'Yearly',
    ],

    'statuses' => [
        'trialing' => 'Trial',
        'active' => 'Active',
        'past_due' => 'Payment overdue',
        'cancelled' => 'Cancelled',
    ],

    'invoice_statuses' => [
        'open' => 'To pay',
        'paid' => 'Paid',
        'void' => 'Void',
    ],

    'plans' => [
        'starter' => 'Starter',
        'growth' => 'Growth',
        'business' => 'Business',
    ],

    'limits' => [
        'users' => 'Team members',
        'products' => 'Products',
        'warehouses' => 'Warehouses',
        'pos_registers' => 'Tills',
        'monthly_orders' => 'Sales orders a month',
    ],

    'features' => [
        'pos' => 'Point of sale',
        'batch_serial' => 'Lots, expiry and serial numbers',
        'forecasting' => 'Reorder suggestions',
        'multi_currency' => 'Multiple currencies',
        'api' => 'Shop API',
        'webhooks' => 'Webhooks',
    ],

    'errors' => [
        'limit_reached' => 'Your :plan plan allows :max :limit. Upgrade to add more.',
        'feature_missing' => ':feature isn’t included in your :plan plan. Upgrade to use it.',
        'no_price' => 'This plan can’t be bought in your billing currency.',
        'gateway_failed' => 'The payment provider could not be reached. Please try again.',
        'nothing_to_cancel' => 'There is no paid plan to cancel.',
        'nothing_to_resume' => 'Your plan is not set to end.',
    ],

    'actions' => [
        'choose_month' => 'Monthly',
        'choose_year' => 'Yearly',
        'portal' => 'Payment details',
        'cancel' => 'Cancel plan',
        'resume' => 'Keep my plan',
        'pay' => 'Pay now',
    ],

    'choose' => [
        'checkout' => 'You’ll pay :price on the payment page, and the plan starts once it’s paid.',
        'prorated' => 'Your plan changes now, at :price; the difference for this period is added to your next invoice.',
        'next_renewal' => 'Your plan changes at the next renewal on :date, at :price.',
    ],

    'state' => [
        'trial' => 'Free trial until :date.',
        'renews' => 'Renews :date (:interval).',
        'ends' => 'Ends :date; it won’t renew.',
        'next_plan' => 'switching to :plan then',
        'grace' => 'Payment overdue. Pay by :date to keep making changes.',
        'locked' => 'Read-only: choose a plan or pay the open invoice to make changes again.',
    ],

    'banner' => [
        'trial' => '{1} Your free trial ends tomorrow.|[2,*] Your free trial ends in :days days.',
        'grace' => 'Your payment is overdue. After :date the company becomes read-only.',
        'locked' => 'This company is read-only until its subscription is paid. You can still view and export everything.',
        'action' => 'Go to billing',
    ],

    'fields' => [
        'number' => 'Invoice',
        'plan' => 'Plan',
        'interval' => 'Billed',
        'gateway' => 'Gateway',
        'period' => 'Period',
        'not_paid' => 'Not paid yet',
        'amount' => 'Amount',
        'status' => 'Status',
        'paid_at' => 'Paid',
        'due' => 'Due :date',
        'trial_ends_at' => 'Trial ends',
        'current_period_end' => 'Paid until',
        'cancel_at_period_end' => 'Ends at period end',
    ],

    'notifications' => [
        'payment_success' => 'Thank you! Your payment was received.',
        'payment_failed' => 'The payment didn’t go through. Please try again.',
        'payment_cancelled' => 'The payment was cancelled.',
        'plan_changed' => 'Your plan is now :plan.',
        'cancelled' => 'Your plan will end at the end of this period.',
        'resumed' => 'Your plan will renew as usual.',
        'invoice_issued_subject' => 'Your :company subscription is due for renewal',
        'invoice_issued_body' => 'Invoice :number for :plan, :amount, is due on :due. Pay it to keep your plan running.',
    ],

    'admin' => [
        'subscription' => 'Subscription',
        'subscriptions' => 'Subscriptions',
        'invoice' => 'Billing invoice',
        'invoices' => 'Billing invoices',
    ],
];
