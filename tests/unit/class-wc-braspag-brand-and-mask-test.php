<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/includes/class-wc-braspag-card-brand.php';
require_once dirname(__DIR__, 2) . '/includes/class-wc-braspag-logger.php';

class WC_Braspag_Brand_And_Mask_Test extends TestCase
{
    public function test_detects_brand_from_number()
    {
        $cases = array(
            '5536 5900 0000 0000' => 'Master',
            '4111111111111111' => 'Visa',
            '376449047333005' => 'Amex',
            '6362970000457013' => 'Elo',
            '6062825624254001' => 'Hipercard',
            '' => '',
            '9999999999999999' => '',
        );

        foreach ($cases as $number => $brand) {
            $this->assertSame($brand, WC_Braspag_Card_Brand::detect($number), (string) $number);
        }
    }

    public function test_masks_print_r_output()
    {
        $log = WC_Braspag_Logger::mask_sensitive(print_r(array(
            'headers' => array('MerchantKey' => 'CHAVESECRETA', 'Authorization' => 'Basic c2VncmVkbw=='),
            'body' => array('CreditCard' => array('CardNumber' => '5536590000000000', 'SecurityCode' => '987')),
        ), true));

        foreach (array('CHAVESECRETA', 'c2VncmVkbw', '5536590000000000', '987') as $secret) {
            $this->assertStringNotContainsString($secret, $log);
        }
        $this->assertStringContainsString('[Authorization] => Basic ***', $log);
        $this->assertStringContainsString('553659******0000', $log);
    }

    public function test_masks_json()
    {
        $log = WC_Braspag_Logger::mask_sensitive('{"cardNumber":"5536 5900 0000 0000","securityCode":"987","access_token":"abc.def"}');

        $this->assertSame('{"cardNumber":"5536 59******0000","securityCode":"***","access_token":"***"}', $log);
    }
}
