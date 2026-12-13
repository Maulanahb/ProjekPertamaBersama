<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Supplier;

class DemoPrivacyMask
{
    public const MASKED_PHONE = '•••-••••-••••';

    public const MASKED_EMAIL = '***@disamarkan.demo';

    public const MASKED_ADDRESS = 'Alamat lengkap disamarkan (Mode Demo)';

    public static function maskPhone(?string $phone): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return $phone;
        }

        return self::MASKED_PHONE;
    }

    public static function maskEmail(?string $email): ?string
    {
        if ($email === null || trim($email) === '') {
            return $email;
        }

        return self::MASKED_EMAIL;
    }

    public static function maskAddress(?string $address): ?string
    {
        if ($address === null || trim($address) === '') {
            return $address;
        }

        return self::MASKED_ADDRESS;
    }

    public static function maskCustomer(?Customer $customer): ?Customer
    {
        if ($customer === null) {
            return null;
        }

        $customer->phone = self::maskPhone($customer->phone);
        $customer->email = self::maskEmail($customer->email);
        $customer->address = self::maskAddress($customer->address);

        return $customer;
    }

    public static function maskSupplier(?Supplier $supplier): ?Supplier
    {
        if ($supplier === null) {
            return null;
        }

        $supplier->phone = self::maskPhone($supplier->phone);
        $supplier->email = self::maskEmail($supplier->email);
        $supplier->address = self::maskAddress($supplier->address);

        return $supplier;
    }
}
