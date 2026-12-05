<?php

/*
| Subscription rules that are platform policy rather than plan data (decision 73).
| Plans, prices, features and limits are data edited in the Super Admin console.
*/

return [
    // Days of normal use, with warnings, after a trial or paid period ends; then read-only.
    'grace_days' => (int) env('PLANS_GRACE_DAYS', 15),
];
