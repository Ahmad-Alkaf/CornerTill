<?php

// English names of the fields that the app validates. Laravel merges this file with
// its own English validation messages. Without a name here, a message shows the key
// of the field (for example "The business.name field must be at least 3 characters.").
return [
    'attributes' => [
        'bill_details.*.quantity' => 'quantity',
        'cashReceived' => 'cash received',
        'countryCallingCode' => 'phone code',
        'customerName' => 'customer name',
        'imageFile' => 'image',
        'logoFile' => 'logo',
        'method' => 'payment method',
        'taxIdentificationNumber' => 'tax identification number',
        'taxPercent' => 'tax rate',
        'business.name' => 'business name',
        'business.address' => 'address',
        'business.city' => 'city',
        'business.country' => 'country',
        'business.countryCallingCode' => 'phone code',
        'business.currency' => 'currency',
        'business.phone' => 'phone number',
        'business.taxPercent' => 'tax rate',
        'business.taxIdentificationNumber' => 'tax identification number',
        'business.logo' => 'logo',
        'business.logoFile' => 'logo',
    ],
];
