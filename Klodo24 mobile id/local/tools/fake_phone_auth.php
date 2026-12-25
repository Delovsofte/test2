<?php
namespace TSolution;

class PhoneAuth
{
    public static function getOptions()
    {
        // Возвращаем, что SMS поддерживается, показывается, требуется и используется
        return [
            true,  // $bPhoneAuthSupported
            true,  // $bPhoneAuthShow
            true,  // $bPhoneAuthRequired
            true,  // $bPhoneAuthUse
        ];
    }
}