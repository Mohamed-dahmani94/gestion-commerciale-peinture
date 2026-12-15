<?php

// رسائل أخطاء الإدخال بالعربية (القواعد غير المترجمة هنا تظهر بالإنجليزية).
return [
    'after_or_equal' => 'يجب أن تكون قيمة :attribute تاريخًا مساويًا لـ :date أو بعده.',
    'array' => 'حقل :attribute غير صحيح.',
    'boolean' => 'يجب أن تكون قيمة :attribute نعم أو لا.',
    'date' => 'يجب أن تكون قيمة :attribute تاريخًا صحيحًا.',
    'different' => 'يجب أن يختلف حقل :attribute عن :other.',
    'distinct' => 'حقل :attribute مكرر.',
    'email' => 'يجب أن تكون قيمة :attribute بريدًا إلكترونيًا صحيحًا.',
    'exists' => 'القيمة المختارة لـ :attribute غير موجودة.',
    'gt' => [
        'numeric' => 'يجب أن تكون قيمة :attribute أكبر من :value.',
        'string' => 'يجب أن يحتوي حقل :attribute على أكثر من :value حرفًا.',
        'array' => 'يجب أن يحتوي حقل :attribute على أكثر من :value عناصر.',
        'file' => 'يجب أن يكون حجم :attribute أكبر من :value كيلوبايت.',
    ],
    'image' => 'يجب أن تكون قيمة :attribute صورة.',
    'in' => 'القيمة المختارة لـ :attribute غير صالحة.',
    'integer' => 'يجب أن تكون قيمة :attribute عددًا صحيحًا.',
    'max' => [
        'numeric' => 'يجب ألا تتجاوز قيمة :attribute :max.',
        'string' => 'يجب ألا يتجاوز حقل :attribute :max حرفًا.',
        'array' => 'يجب ألا يحتوي حقل :attribute على أكثر من :max عناصر.',
        'file' => 'يجب ألا يتجاوز حجم :attribute :max كيلوبايت.',
    ],
    'min' => [
        'numeric' => 'يجب أن تكون قيمة :attribute على الأقل :min.',
        'string' => 'يجب أن يحتوي حقل :attribute على :min أحرف على الأقل.',
        'array' => 'يجب أن يحتوي حقل :attribute على :min عناصر على الأقل.',
        'file' => 'يجب أن يكون حجم :attribute :min كيلوبايت على الأقل.',
    ],
    'numeric' => 'يجب أن تكون قيمة :attribute رقمًا.',
    'present' => 'يجب أن يكون حقل :attribute موجودًا.',
    'regex' => 'صيغة حقل :attribute غير صحيحة.',
    'required' => 'حقل :attribute إجباري.',
    'required_if' => 'حقل :attribute إجباري عندما يكون :other هو :value.',
    'required_without' => 'حقل :attribute إجباري عند غياب :values.',
    'string' => 'يجب أن تكون قيمة :attribute نصًا.',
    'unique' => 'قيمة :attribute مستعملة من قبل.',
    'uuid' => 'يجب أن تكون قيمة :attribute معرّفًا صحيحًا.',

    'attributes' => require __DIR__.'/attributs.php',
];
