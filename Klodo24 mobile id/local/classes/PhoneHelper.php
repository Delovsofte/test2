<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

class PhoneHelper
{
    public static function normalize($phone)
    {
        // Удаляем кавычки, пробелы, скобки
        $phone = preg_replace('/[^\d+]/', '', (string)$phone);
        // Удаляем лишние символы
        $phone = trim($phone);

        if (preg_match('/^8(\d{10})$/', $phone, $m)) {
            return '+7' . $m[1];
        } elseif (preg_match('/^7(\d{10})$/', $phone, $m)) {
            return '+' . $phone;
        } elseif (preg_match('/^\+7(\d{10})$/', $phone, $m)) {
            return $phone;
        }

        return $phone;
    }
}