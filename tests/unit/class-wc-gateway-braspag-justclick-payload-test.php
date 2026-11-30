<?php

use PHPUnit\Framework\TestCase;

if (function_exists('apply_filters') === false) {
    function apply_filters($tag, $value)
    {
        return $value;
    }
}

if (class_exists('WC_Gateway_Braspag') === false) {
    class WC_Gateway_Braspag
    {
        protected function get_logged_in_customer_id()
        {
            return 1;
        }

        public function get_braspag_payment_provider($brand, $test_mode)
        {
            return 'Simulado';
        }
    }
}

if (class_exists('WC_Braspag_Payment_Tokens') === false) {
    class WC_Braspag_Payment_Tokens
    {
        public static function get_customer_token()
        {
            return new class {
                public function get_meta($key)
                {
                    return 'Master';
                }
            };
        }
    }
}

$braspag_methods = dirname(__DIR__, 2) . '/includes/payment-methods/';
require_once dirname(__DIR__, 2) . '/includes/class-wc-braspag-auth3ds-v3-gate.php';
require_once $braspag_methods . 'class-wc-gateway-braspag-creditcard.php';
require_once $braspag_methods . 'class-wc-gateway-braspag-creditcard-justclick.php';

class WC_Gateway_Braspag_JustClick_Payload_Test extends TestCase
{
    private function gateway($class, array $properties)
    {
        $reflection = new ReflectionClass($class);
        $gateway = $reflection->newInstanceWithoutConstructor();

        foreach ($properties as $name => $value) {
            // soft_descriptor não é declarada na classe (propriedade dinâmica).
            if ($reflection->hasProperty($name) === false) {
                $gateway->$name = $value;
                continue;
            }

            $property = $reflection->getProperty($name);
            $property->setAccessible(true);
            $property->setValue($gateway, $value);
        }

        return $gateway;
    }

    private function order($payment_method)
    {
        return new class($payment_method) {
            private $payment_method;

            public function __construct($payment_method)
            {
                $this->payment_method = $payment_method;
            }

            public function get_payment_method()
            {
                return $this->payment_method;
            }

            public function get_total()
            {
                return 15;
            }
        };
    }

    private function checkout()
    {
        return new class {
            public function get_value($key)
            {
                return null;
            }
        };
    }

    private function build_3ds($payment_method)
    {
        $gateway = $this->gateway('WC_Gateway_Braspag_CreditCard', array('auth3ds20_mpi_is_active' => 'yes'));

        return $gateway->braspag_pagador_creditcard_payment_request_auth3ds20_builder(
            array(),
            $this->order($payment_method),
            $this->checkout(),
            null
        );
    }

    public function test_justclick_does_not_send_external_authentication()
    {
        $this->assertArrayNotHasKey('ExternalAuthentication', $this->build_3ds('braspag_creditcard_justclick'));
    }

    public function test_credit_card_still_sends_external_authentication()
    {
        $this->assertArrayHasKey('ExternalAuthentication', $this->build_3ds('braspag_creditcard'));
    }

    public function test_justclick_keeps_partner_soft_descriptor_and_indicator()
    {
        $gateway = $this->gateway('WC_Gateway_Braspag_CreditCard_JustClick', array(
            'soft_descriptor' => 'LOJA',
            'extra_data_collection' => array(),
        ));

        $payload = $gateway->braspag_pagador_creditcard_justclick_payment_request_builder(
            array(),
            $this->order('braspag_creditcard_justclick'),
            $this->checkout(),
            null
        );

        $this->assertSame('WOO', $payload['Partner']);
        $this->assertSame('LOJA', $payload['SoftDescriptor']);
        $this->assertSame('CredentialsOnFile', $payload['InitiatedTransactionIndicator']['Subcategory']);
        $this->assertFalse($payload['Authenticate']);
    }
}
