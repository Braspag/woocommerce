<?php
if (defined('ABSPATH') === FALSE) {
    exit;
}

/**
 * Detecta a bandeira pelo número do cartão. Usado como reserva quando o campo
 * oculto preenchido pelo `assets/js/braspag.js` chega vazio no servidor.
 */
class WC_Braspag_Card_Brand
{
    /**
     * Mesma ordem e mesmos critérios da tabela `braspagCards` do braspag.js:
     * [typeName, regex_include, patterns (prefixos)].
     */
    private static $cards = array(
        array('Naranja e Nevada', '^(589562)', array(5895)),
        array('Elo', '^(40117[89]|431274|438935|451416|457393|45763[12]|504175|506(699|7[0-6][0-9]|77[0-8])|509[0-9]{3}|636297|636368|6500(31|33|3[5-9]|4[0-9]|5[01])|6504(0[5-9]|[1-3][0-9])|650(48[5-9]|49[0-9]|5[0-2][0-9]|53[0-8])|650(54[1-9]|5[5-8][0-9]|59[0-8])|650(70[0-9]|71[0-8])|65072[0-7]|650(90[1-9]|91[0-9]|920)|651(65[2-9]|6[6-7][0-9])|6550[01][0-9]|655(02[1-9]|0[3-4][0-9]|05[0-8]))', array(6363, 4389, 5041, 4514, 6362, 5067, 4576)),
        array('Carnet', '^(286900|502275|506(199|2(0[1-6]|1[2-578]|2[289]|3[67]|4[579]|5[01345789]|6[1-79]|7[02-9]|8[0-7]|9[234679])|3(0[0-9]|1[1-479]|2[0239]|3[02-79]|4[0-49]|5[0-79]|6[014-79]|7[0-4679]|8[023467]|9[1234689])|4(0[0-8]|1[0-7]|2[0-46789]|3[0-9]|4[0-69]|5[0-79]|6[0-38]))|588772|604622|606333|627535|636(318|379)|639(388|484|559))', array(2869, 5022, 5061, 5062, 5064, 5887, 6046, 6063, 6275, 6363, 6393, 6394, 6395)),
        array('Cabal', '^((627170)|(589657)|(603522)|(604((20[1-9])|(2[1-9][0-9])|(3[0-9]{2})|(400))))', array(6042, 6043, 6271, 6035, 5896)),
        array('Visa', '^(4)', array(4)),
        array('Master', '', array(5018, 502, 503, 506, 56, 58, 639, 6220, 67)),
        array('Master', '', array(51, 52, 53, 54, 55, 22, 23, 24, 25, 26, 27)),
        array('Amex', '^((34)|(37))', array(34, 37)),
        array('Diners', '^(36)', array(30, 36, 38, 39)),
        array('Discover', '^(6011|65|64[4-9]|622)', array(6011, 622, 64, 65)),
        array('Jcb', '', array(35)),
        array('Hiper', '', array(63)),
        array('Hipercard', '^((606282)|(637095)|(637568)|(637599)|(637609)|(637612))', array(38, 60, 6062, 6370, 6375, 6376)),
        array('Aura', '', array(50)),
    );

    /**
     * @param string $number
     * @return string Nome da bandeira ou string vazia quando não reconhecida.
     */
    public static function detect($number)
    {
        $number = preg_replace('/\D+/', '', (string) $number);

        if ('' === $number) {
            return '';
        }

        foreach (self::$cards as $card) {
            list($brand, $regex, $patterns) = $card;

            if ('' !== $regex && preg_match('/' . $regex . '/', $number) === 1) {
                return $brand;
            }

            foreach ($patterns as $pattern) {
                if (0 === strpos($number, (string) $pattern)) {
                    return $brand;
                }
            }
        }

        return '';
    }
}
