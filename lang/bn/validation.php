<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | Bangla versions of the default validator messages. Keys mirror
    | lang/en/validation.php exactly.
    |
    */

    'accepted' => ':attribute অবশ্যই গ্রহণ করতে হবে।',
    'accepted_if' => ':other যখন :value, তখন :attribute অবশ্যই গ্রহণ করতে হবে।',
    'active_url' => ':attribute অবশ্যই একটি সঠিক URL হতে হবে।',
    'after' => ':attribute অবশ্যই :date-এর পরের তারিখ হতে হবে।',
    'after_or_equal' => ':attribute অবশ্যই :date বা তার পরের তারিখ হতে হবে।',
    'alpha' => ':attribute-এ শুধু অক্ষর থাকতে পারবে।',
    'alpha_dash' => ':attribute-এ শুধু অক্ষর, সংখ্যা, ড্যাশ ও আন্ডারস্কোর থাকতে পারবে।',
    'alpha_num' => ':attribute-এ শুধু অক্ষর ও সংখ্যা থাকতে পারবে।',
    'any_of' => ':attribute সঠিক নয়।',
    'array' => ':attribute অবশ্যই একটি তালিকা (array) হতে হবে।',
    'array_keys' => ':attribute-এ শুধু এই কী-গুলো থাকতে পারবে: :values।',
    'ascii' => ':attribute-এ শুধু এক-বাইটের ইংরেজি অক্ষর, সংখ্যা ও চিহ্ন থাকতে পারবে।',
    'base64' => ':attribute অবশ্যই একটি সঠিক Base64 স্ট্রিং হতে হবে।',
    'before' => ':attribute অবশ্যই :date-এর আগের তারিখ হতে হবে।',
    'before_or_equal' => ':attribute অবশ্যই :date বা তার আগের তারিখ হতে হবে।',
    'between' => [
        'array' => ':attribute-এ :min থেকে :max টি আইটেম থাকতে হবে।',
        'file' => ':attribute অবশ্যই :min থেকে :max কিলোবাইটের মধ্যে হতে হবে।',
        'numeric' => ':attribute অবশ্যই :min থেকে :max-এর মধ্যে হতে হবে।',
        'string' => ':attribute অবশ্যই :min থেকে :max অক্ষরের মধ্যে হতে হবে।',
    ],
    'boolean' => ':attribute অবশ্যই হ্যাঁ বা না হতে হবে।',
    'can' => ':attribute-এ একটি অননুমোদিত মান আছে।',
    'confirmed' => ':attribute নিশ্চিতকরণ মেলেনি।',
    'contains' => ':attribute-এ একটি প্রয়োজনীয় মান নেই।',
    'current_password' => 'পাসওয়ার্ডটি সঠিক নয়।',
    'date' => ':attribute অবশ্যই একটি সঠিক তারিখ হতে হবে।',
    'date_equals' => ':attribute অবশ্যই :date তারিখ হতে হবে।',
    'date_format' => ':attribute অবশ্যই :format ফরম্যাটে হতে হবে।',
    'decimal' => ':attribute-এ অবশ্যই দশমিকের পর :decimal ঘর থাকতে হবে।',
    'declined' => ':attribute অবশ্যই প্রত্যাখ্যান করতে হবে।',
    'declined_if' => ':other যখন :value, তখন :attribute অবশ্যই প্রত্যাখ্যান করতে হবে।',
    'different' => ':attribute এবং :other অবশ্যই আলাদা হতে হবে।',
    'digits' => ':attribute অবশ্যই :digits অঙ্কের হতে হবে।',
    'digits_between' => ':attribute অবশ্যই :min থেকে :max অঙ্কের মধ্যে হতে হবে।',
    'dimensions' => ':attribute-এর ছবির মাপ সঠিক নয়।',
    'distinct' => ':attribute-এ একই মান একাধিকবার আছে।',
    'doesnt_contain' => ':attribute-এ এগুলোর কোনোটি থাকা যাবে না: :values।',
    'doesnt_end_with' => ':attribute এগুলোর কোনোটি দিয়ে শেষ হতে পারবে না: :values।',
    'doesnt_start_with' => ':attribute এগুলোর কোনোটি দিয়ে শুরু হতে পারবে না: :values।',
    'email' => ':attribute অবশ্যই একটি সঠিক ইমেইল ঠিকানা হতে হবে।',
    'encoding' => ':attribute অবশ্যই :encoding এনকোডিংয়ে হতে হবে।',
    'ends_with' => ':attribute অবশ্যই এগুলোর একটি দিয়ে শেষ হতে হবে: :values।',
    'enum' => 'নির্বাচিত :attribute সঠিক নয়।',
    'exists' => 'নির্বাচিত :attribute সঠিক নয়।',
    'extensions' => ':attribute-এর এক্সটেনশন অবশ্যই এগুলোর একটি হতে হবে: :values।',
    'file' => ':attribute অবশ্যই একটি ফাইল হতে হবে।',
    'filled' => ':attribute-এ অবশ্যই একটি মান থাকতে হবে।',
    'gt' => [
        'array' => ':attribute-এ :value টির বেশি আইটেম থাকতে হবে।',
        'file' => ':attribute অবশ্যই :value কিলোবাইটের বেশি হতে হবে।',
        'numeric' => ':attribute অবশ্যই :value-এর বেশি হতে হবে।',
        'string' => ':attribute অবশ্যই :value অক্ষরের বেশি হতে হবে।',
    ],
    'gte' => [
        'array' => ':attribute-এ অন্তত :value টি আইটেম থাকতে হবে।',
        'file' => ':attribute অবশ্যই :value কিলোবাইট বা তার বেশি হতে হবে।',
        'numeric' => ':attribute অবশ্যই :value বা তার বেশি হতে হবে।',
        'string' => ':attribute অবশ্যই :value অক্ষর বা তার বেশি হতে হবে।',
    ],
    'hex_color' => ':attribute অবশ্যই একটি সঠিক হেক্সাডেসিমেল রং হতে হবে।',
    'image' => ':attribute অবশ্যই একটি ছবি হতে হবে।',
    'in' => 'নির্বাচিত :attribute সঠিক নয়।',
    'in_array' => ':attribute অবশ্যই :other-এ থাকতে হবে।',
    'in_array_keys' => ':attribute-এ এই কী-গুলোর অন্তত একটি থাকতে হবে: :values।',
    'integer' => ':attribute অবশ্যই একটি পূর্ণসংখ্যা হতে হবে।',
    'ip' => ':attribute অবশ্যই একটি সঠিক IP ঠিকানা হতে হবে।',
    'ipv4' => ':attribute অবশ্যই একটি সঠিক IPv4 ঠিকানা হতে হবে।',
    'ipv6' => ':attribute অবশ্যই একটি সঠিক IPv6 ঠিকানা হতে হবে।',
    'json' => ':attribute অবশ্যই একটি সঠিক JSON স্ট্রিং হতে হবে।',
    'list' => ':attribute অবশ্যই একটি তালিকা হতে হবে।',
    'lowercase' => ':attribute অবশ্যই ছোট হাতের অক্ষরে হতে হবে।',
    'lt' => [
        'array' => ':attribute-এ :value টির কম আইটেম থাকতে হবে।',
        'file' => ':attribute অবশ্যই :value কিলোবাইটের কম হতে হবে।',
        'numeric' => ':attribute অবশ্যই :value-এর কম হতে হবে।',
        'string' => ':attribute অবশ্যই :value অক্ষরের কম হতে হবে।',
    ],
    'lte' => [
        'array' => ':attribute-এ :value টির বেশি আইটেম থাকতে পারবে না।',
        'file' => ':attribute অবশ্যই :value কিলোবাইট বা তার কম হতে হবে।',
        'numeric' => ':attribute অবশ্যই :value বা তার কম হতে হবে।',
        'string' => ':attribute অবশ্যই :value অক্ষর বা তার কম হতে হবে।',
    ],
    'mac_address' => ':attribute অবশ্যই একটি সঠিক MAC ঠিকানা হতে হবে।',
    'max' => [
        'array' => ':attribute-এ :max টির বেশি আইটেম থাকতে পারবে না।',
        'file' => ':attribute :max কিলোবাইটের বেশি হতে পারবে না।',
        'numeric' => ':attribute :max-এর বেশি হতে পারবে না।',
        'string' => ':attribute :max অক্ষরের বেশি হতে পারবে না।',
    ],
    'max_digits' => ':attribute-এ :max অঙ্কের বেশি থাকতে পারবে না।',
    'mimes' => ':attribute অবশ্যই এই ধরনের ফাইল হতে হবে: :values।',
    'mimetypes' => ':attribute অবশ্যই এই ধরনের ফাইল হতে হবে: :values।',
    'min' => [
        'array' => ':attribute-এ অন্তত :min টি আইটেম থাকতে হবে।',
        'file' => ':attribute অন্তত :min কিলোবাইট হতে হবে।',
        'numeric' => ':attribute অন্তত :min হতে হবে।',
        'string' => ':attribute অন্তত :min অক্ষরের হতে হবে।',
    ],
    'min_digits' => ':attribute-এ অন্তত :min অঙ্ক থাকতে হবে।',
    'missing' => ':attribute থাকা যাবে না।',
    'missing_if' => ':other যখন :value, তখন :attribute থাকা যাবে না।',
    'missing_unless' => ':other :value না হলে :attribute থাকা যাবে না।',
    'missing_with' => ':values থাকলে :attribute থাকা যাবে না।',
    'missing_with_all' => ':values সবগুলো থাকলে :attribute থাকা যাবে না।',
    'multiple_of' => ':attribute অবশ্যই :value-এর গুণিতক হতে হবে।',
    'not_in' => 'নির্বাচিত :attribute সঠিক নয়।',
    'not_regex' => ':attribute-এর ফরম্যাট সঠিক নয়।',
    'numeric' => ':attribute অবশ্যই একটি সংখ্যা হতে হবে।',
    'password' => [
        'letters' => ':attribute-এ অন্তত একটি অক্ষর থাকতে হবে।',
        'mixed' => ':attribute-এ অন্তত একটি বড় হাতের ও একটি ছোট হাতের অক্ষর থাকতে হবে।',
        'numbers' => ':attribute-এ অন্তত একটি সংখ্যা থাকতে হবে।',
        'symbols' => ':attribute-এ অন্তত একটি চিহ্ন থাকতে হবে।',
        'uncompromised' => 'এই :attribute একটি ডেটা ফাঁসের ঘটনায় পাওয়া গেছে। অনুগ্রহ করে অন্য :attribute বেছে নিন।',
    ],
    'present' => ':attribute অবশ্যই থাকতে হবে।',
    'present_if' => ':other যখন :value, তখন :attribute অবশ্যই থাকতে হবে।',
    'present_unless' => ':other :value না হলে :attribute অবশ্যই থাকতে হবে।',
    'present_with' => ':values থাকলে :attribute অবশ্যই থাকতে হবে।',
    'present_with_all' => ':values সবগুলো থাকলে :attribute অবশ্যই থাকতে হবে।',
    'prohibited' => ':attribute দেওয়া নিষেধ।',
    'prohibited_if' => ':other যখন :value, তখন :attribute দেওয়া নিষেধ।',
    'prohibited_if_accepted' => ':other গ্রহণ করা হলে :attribute দেওয়া নিষেধ।',
    'prohibited_if_declined' => ':other প্রত্যাখ্যান করা হলে :attribute দেওয়া নিষেধ।',
    'prohibited_unless' => ':other :values-এর মধ্যে না থাকলে :attribute দেওয়া নিষেধ।',
    'prohibits' => ':attribute থাকলে :other দেওয়া যাবে না।',
    'regex' => ':attribute-এর ফরম্যাট সঠিক নয়।',
    'required' => ':attribute আবশ্যক।',
    'required_array_keys' => ':attribute-এ এগুলোর জন্য মান থাকতে হবে: :values।',
    'required_if' => ':other যখন :value, তখন :attribute আবশ্যক।',
    'required_if_accepted' => ':other গ্রহণ করা হলে :attribute আবশ্যক।',
    'required_if_declined' => ':other প্রত্যাখ্যান করা হলে :attribute আবশ্যক।',
    'required_unless' => ':other :values-এর মধ্যে না থাকলে :attribute আবশ্যক।',
    'required_with' => ':values থাকলে :attribute আবশ্যক।',
    'required_with_all' => ':values সবগুলো থাকলে :attribute আবশ্যক।',
    'required_without' => ':values না থাকলে :attribute আবশ্যক।',
    'required_without_all' => ':values-এর কোনোটি না থাকলে :attribute আবশ্যক।',
    'same' => ':attribute অবশ্যই :other-এর সাথে মিলতে হবে।',
    'size' => [
        'array' => ':attribute-এ অবশ্যই :size টি আইটেম থাকতে হবে।',
        'file' => ':attribute অবশ্যই :size কিলোবাইট হতে হবে।',
        'numeric' => ':attribute অবশ্যই :size হতে হবে।',
        'string' => ':attribute অবশ্যই :size অক্ষরের হতে হবে।',
    ],
    'starts_with' => ':attribute অবশ্যই এগুলোর একটি দিয়ে শুরু হতে হবে: :values।',
    'string' => ':attribute অবশ্যই লেখা (স্ট্রিং) হতে হবে।',
    'timezone' => ':attribute অবশ্যই একটি সঠিক টাইমজোন হতে হবে।',
    'unique' => 'এই :attribute ইতিমধ্যে ব্যবহৃত হয়েছে।',
    'uploaded' => ':attribute আপলোড করা যায়নি।',
    'uppercase' => ':attribute অবশ্যই বড় হাতের অক্ষরে হতে হবে।',
    'url' => ':attribute অবশ্যই একটি সঠিক URL হতে হবে।',
    'ulid' => ':attribute অবশ্যই একটি সঠিক ULID হতে হবে।',
    'uuid' => ':attribute অবশ্যই একটি সঠিক UUID হতে হবে।',

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Language Lines
    |--------------------------------------------------------------------------
    */

    'custom' => [
        'attribute-name' => [
            'rule-name' => 'custom-message',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Attributes
    |--------------------------------------------------------------------------
    */

    'attributes' => [],

];
