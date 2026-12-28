<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class WC_Gateway_Braspag
 */
class WC_Gateway_Braspag extends WC_Braspag_Payment_Gateway
{
    public $enabled;
    public $id;
    public $title;
    public $has_fields;
    public $method_title;
    public $supports;
    protected $init_settings;
    public $method_description;
    protected $test_mode;
    protected $antifraud_enabled;
    protected $antifraud_status;
    protected $antifraud_finger_print_org_id;
    protected $antifraud_finger_print_session_id;
    protected $antifraud_finger_print_merchant_id;
    protected $antifraud_finger_print_id;
    protected $extra_data_collection;
    protected $soft_descriptor;
    protected $silentorderpost_enabled;
    protected $auth3DS_enabled;
    protected $verifycard_enabled;

    public function __construct()
    {
        $this->id = 'braspag';
        $this->method_title = __('Braspag', 'woocommerce-braspag');
        $this->method_description = __('Braspag Payment Gateway general configurations.');
        /* translators: 1) link to Braspag register page 2) link to Braspag api keys page */
        $this->has_fields = false;
        $this->supports = array(
            'add_payment_method'
        );

        // Load the form fields.
        $this->init_form_fields();

        // Load the settings.
        $this->init_settings();

        // Load the settings extra data collection.
        $this->settings_extra_data();

        // Get setting values.
        $this->title = 'Braspag';

        $this->enabled = $this->get_option('enabled');
        $this->test_mode = 'yes' === $this->get_option('test_mode');

        $this->silentorderpost_enabled = $this->get_option('silentpost_enabled');
        $this->auth3DS_enabled = $this->get_option('auth3ds20_mpi_is_active');
        $this->verifycard_enabled = $this->get_option('verifycard_enabled');

        $this->antifraud_enabled = 'yes' === $this->get_option('antifraud_enabled');
        $this->antifraud_finger_print_org_id = $this->get_option('antifraud_finger_print_org_id');
        $this->antifraud_finger_print_merchant_id = $this->get_option('antifraud_finger_print_merchant_id');
        $this->antifraud_finger_print_session_id = $this->get_option('antifraud_finger_print_session_id');

        if (WC()->cart) {
            $this->antifraud_finger_print_id = WC()->cart->get_cart_hash();
        }

        $this->antifraud_finger_print_session_id = $this->antifraud_finger_print_merchant_id . $this->antifraud_finger_print_id;

        // Hooks.
        add_action('wp_enqueue_scripts', array($this, 'payment_scripts'));
        add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));

        add_filter('woocommerce_order_button_html', array($this, 'wc_gateway_braspag_order_button_html'));

        add_action('woocommerce_review_order_before_payment', array($this, 'get_braspag_auth3ds20_elements'));
        add_action('woocommerce_review_order_before_payment', array($this, 'get_braspag_authsop_elements'));

        add_action('admin_menu', array($this, 'settings_menu'), 60);
    }

    public function settings_extra_data()
    {
        $this->extra_data_collection = [
            [
                "Name" => 'Plataforma',
                "Value" => 'woocommerce'
            ]
        ];
    }

    public function settings_menu()
    {
        add_submenu_page(
            'woocommerce',
            __('Sellers', 'wc-braspag'),
            __('Sellers', 'wc-braspag'),
            'manage_options',
            'woocommerce-extra-checkout-fields-for-brazil',
            array($this, 'html_settings_page')
        );
    }

    public function html_settings_page()
    {
        include dirname(__FILE__) . '/views/html-settings-page.php';
    }

    /**
     * Campos hidden consumidos pelo fluxo v3 (assets/js/braspag-auth3ds-v3.js
     * + WC_Braspag_Mpi_V3_Ajax): o JS preenche `.bpmpi_v3_*` com o resultado
     * de `validate()` (ou da decisão de "autorizar mesmo assim", conforme
     * `auth3ds20_mpi_authorize_on_*`) antes de liberar o submit do form.
     * Os builders de crédito/débito (`braspag_pagador_*_payment_request_auth3ds20_builder`)
     * leem esses campos via `$checkout->get_value()`.
     *
     * @param $fields
     */
    public function get_braspag_auth3ds20_elements($fields)
    {
        $auth3ds_params = apply_filters(
            'wc_gateway_braspag_pagador_auth3ds20_params',
            array('isTestEnvironment' => $this->test_mode)
        );

        if (empty($auth3ds_params['isBpmpiEnabledCC']) && empty($auth3ds_params['isBpmpiEnabledDC'])) {
            return;
        }

        echo '<div id="bpmpi_v3_data">
                <input type="hidden" name="bpmpi_v3_failure_type" class="bpmpi_v3_failure_type" value=""/>
                <input type="hidden" name="bpmpi_v3_cavv" class="bpmpi_v3_cavv" value=""/>
                <input type="hidden" name="bpmpi_v3_xid" class="bpmpi_v3_xid" value=""/>
                <input type="hidden" name="bpmpi_v3_eci" class="bpmpi_v3_eci" value=""/>
                <input type="hidden" name="bpmpi_v3_version" class="bpmpi_v3_version" value=""/>
                <input type="hidden" name="bpmpi_v3_reference_id" class="bpmpi_v3_reference_id" value=""/>
                <input type="hidden" name="bpmpi_v3_data_only" class="bpmpi_v3_data_only" value=""/>
            </div>
            ';
    }

    /**
     * @param $fields
     */
    public function get_braspag_authsop_elements($fields)
    {
        echo '<div id="bpsop_data">
                <div id="bpsop_data_token">
                    <input type="hidden" name="bp-sop-cardtype" id="bp-sop-cardtype" class="bp-sop-cardtype"/>
                    <input type="hidden" name="bp-sop-cardexpirationdate" id="bp-sop-cardexpirationdate" class="bp-sop-cardexpirationdate"/>
                    <input type="hidden" name="bp-sop-cardnumber" id="bp-sop-cardnumber" class="bp-sop-cardnumber"/>
                </div>
            </div>
        ';
    }

    /**
     * @param $cart
     * @return array
     */
    public function get_auth3ds20_elements_fields_cart($cart)
    {

        $cart_items = [];
        foreach ($cart->get_cart_contents() as $key => $cart_content) {
            $cart_items[] = [
                "bpmpi_cart_{$key}}_description" => $cart_content['data']->get_description(),
                "bpmpi_cart_{$key}_name" => $cart_content['data']->get_name(),
                "bpmpi_cart_{$key}_sku" => $cart_content['data']->get_sku(),
                "bpmpi_cart_{$key}_quantity" => $cart_content->quantity,
                "bpmpi_cart_{$key}_unitprice" => $cart_content['data']->get_price()
            ];
        }

        return $cart_items;
    }

    public function wc_gateway_braspag_order_button_html()
    {
        $order_button_text = __("Finalizar Pedido", 'woocommerce-braspag');
        echo '<button type="button" class="button alt" class="woocommerce-checkout-place-order-braspag" name="woocommerce_checkout_place_order" id="place_order" onclick="braspag.placeOrder();" value="' . esc_attr($order_button_text) . '" data-value="' . esc_attr($order_button_text) . '">' . esc_html($order_button_text) . '</button>';
    }

    /**
     * @return mixed|void
     */
    public function get_supported_currency()
    {
        return apply_filters(
            'wc_braspag_supported_currencies',
            array(
                'BRL',
            )
        );
    }

    /**
     * @return mixed|void
     */
    public function get_logged_in_customer_id()
    {
        return apply_filters('woocommerce_checkout_customer_id', get_current_user_id());
    }

    /**
     * @return bool
     */
    public function is_available()
    {
        return false;
    }

    public function init_form_fields()
    {
        $this->form_fields = require(dirname(__FILE__) . '/admin/braspag-settings.php');
    }

    public function payment_scripts()
    {
        // If Braspag is not enabled bail.
        if ('no' === $this->enabled) {
            return;
        }

        $suffix = defined('SCRIPT_DEBUG') && SCRIPT_DEBUG ? '' : '.min';

        if ($this->auth3DS_enabled == 'yes') {
            // Adiciona o jQuery BlockUI a partir da CDN
            wp_register_script('jquery-blockui', 'https://cdnjs.cloudflare.com/ajax/libs/jquery.blockUI/2.70/jquery.blockUI.min.js', array('jquery'), '2.70', false);
            wp_enqueue_script('jquery-blockui');
        }

        wp_register_style('wc-braspag', plugins_url('assets/css/braspag-styles.css', WC_BRASPAG_MAIN_FILE), array(), WC_BRASPAG_VERSION);
        wp_enqueue_style('wc-braspag');

        wp_register_script('wc-braspag', plugins_url('assets/js/braspag.js', WC_BRASPAG_MAIN_FILE), array('prototype', 'jquery-payment', 'jquery-blockui'), WC_BRASPAG_VERSION, true);
        wp_enqueue_script('wc-braspag');

        if ($this->silentorderpost_enabled == 'yes') {
            if ($this->test_mode == 'yes') {
                wp_register_script('wc-braspag-silent-order-post', "https://transactionsandbox.pagador.com.br/post/Scripts/silentorderpost-1.0.min.js", array(), '', false);
                wp_enqueue_script('wc-braspag-silent-order-post');
            } else {
                wp_register_script('wc-braspag-silent-order-post', "https://www.pagador.com.br/post/scripts/silentorderpost-1.0.min.js", array(), '', false);
                wp_enqueue_script('wc-braspag-silent-order-post');
            }

            $this->payment_scripts_authsop();
        }

        if ($this->verifycard_enabled == 'yes') {
            $this->payment_scripts_verifycard();
        }

        wp_register_script('wc-braspag-antifraud-fingerprint', "https://h.online-metrix.net/fp/tags.js?org_id={$this->antifraud_finger_print_org_id}&session_id={$this->antifraud_finger_print_session_id}", array(), '', false);
        wp_enqueue_script('wc-braspag-antifraud-fingerprint');

        $this->payment_scripts_auth3ds20();
        $this->maybe_enqueue_client_logger();
    }

    /**
     * @throws WC_Braspag_Exception
     */
    public function payment_scripts_verifycard()
    {
        $verifycard_params = apply_filters(
            'wc_gateway_braspag_pagador_verifycard_params',
            array(
                'isTestEnvironment' => $this->test_mode
            )
        );

        wp_register_script('wc-braspag-verifycard', plugins_url('assets/js/braspag-verifycard.js', WC_BRASPAG_MAIN_FILE), array(), WC_BRASPAG_VERSION, true);
        wp_enqueue_script('wc-braspag-verifycard');

        if ($this->test_mode == 'yes') {
            $url = 'https://apisandbox.braspag.com.br/v2/verifycard';
            $enviroment = 'sandbox';
        } else {
            $url = 'https://api.braspag.com.br/v2/verifycard';
            $enviroment = 'production';
        }

        $merchant_id = $this->get_option('merchant_id');
        $merchant_key = $this->get_option('merchant_key');
        $uuid = wp_generate_uuid4();

        wp_localize_script(
            'wc-braspag-verifycard',
            'braspag_verifycard_params',
            apply_filters(
                'wc_gateway_braspag_pagador_verifycard_params',
                array(
                    'bpMerchantId' => $merchant_id,
                    'bpMerchantKey' => $merchant_key,
                    'bpEnvironment' => $enviroment,
                    'apiUrl' => $url,
                    'testMode' => $this->test_mode,
                    'uuid' => $uuid,
                    'enable' => $this->get_option('verifycard_enabled', 'false'),
                )
            )
        );
    }

    /**
     * @throws WC_Braspag_Exception
     */
    public function payment_scripts_authsop()
    {
        $authsop_params = apply_filters(
            'wc_gateway_braspag_pagador_authsop_params',
            array(
                'isTestEnvironment' => $this->test_mode
            )
        );

        wp_register_script('wc-braspag-authsop', plugins_url('assets/js/braspag-authsop.js', WC_BRASPAG_MAIN_FILE), array(), WC_BRASPAG_VERSION, true);
        wp_enqueue_script('wc-braspag-authsop');

        if ($this->test_mode == 'yes') {
            $url = 'https://transactionsandbox.pagador.com.br/post/api/public/v2';
            $enviroment = 'sandbox';
        } else {
            $url = 'https://www.pagador.com.br/post/api/public/v2';
            $enviroment = 'production';
        }

        $sop_oauth_client_id = $this->get_option('silentpost_oauth_client_id');
        $sop_merchant_id = $this->get_option('silentpost_merchant_id');
        $merchant_id = $this->get_option('merchant_id');

        $auth_sop_token = $this->get_oauth_token_sop();

        $access_sop_token = $this->get_access_token_sop($url, 'accesstoken', 'POST', $auth_sop_token, $sop_merchant_id);

        wp_localize_script(
            'wc-braspag-authsop',
            'braspag_authsop_params',
            apply_filters(
                'wc_gateway_braspag_pagador_authsop_params',
                array(
                    'bpMerchantId' => $merchant_id,
                    'bpClientId' => $sop_oauth_client_id,
                    'bpMerchantIdSOP' => $sop_merchant_id,
                    'bpOauthToken' => $auth_sop_token,
                    'bpAccessToken' => $access_sop_token,
                    'bpEnvironment' => $enviroment,
                    'testMode' => $this->test_mode,
                    'provider' => 'brasppag',
                    'enable' => $this->get_option('silentpost_enabled', 'false'),
                    'verifyCard' => $this->get_option('silentpost_verify_enable', 'false'),
                    'binQuery' => $this->get_option('silentpost_binquery_enable', 'false'),
                    'tokenize' => $this->get_option('silentpost_token_type', 'no'),
                    'language' => $this->get_option('silentpost_language', 'pt'),
                    'cvvrequired' => $this->get_option('silentpost_cvvrequired', 'true'),
                )
            )
        );
    }

    /**
     * Registra e enfileira os scripts do MPI v3 (Cardinal Commerce), em
     * substituição ao driver client-side v2 (`BP.Mpi.3ds20.min.js` +
     * `braspag-auth3ds20*.js`). O fluxo agora é: init/enroll/validate são
     * chamados via AJAX (server-to-server, ver WC_Braspag_Mpi_V3_Ajax); o
     * JS só carrega `mpi.js`/`mpiHelpers.js`, sincroniza o cartão
     * (`MPI.updateCard()`) e exibe o challenge (`MPI.challenge()`) quando
     * necessário — nunca envia o número do cartão para o backend do
     * merchant nessa etapa.
     *
     * @throws WC_Braspag_Exception
     */
    public function payment_scripts_auth3ds20()
    {
        $auth3ds_params = apply_filters(
            'wc_gateway_braspag_pagador_auth3ds20_params',
            array(
                'isTestEnvironment' => $this->test_mode
            )
        );

        if (empty($auth3ds_params['isBpmpiEnabledCC']) && empty($auth3ds_params['isBpmpiEnabledDC'])) {
            return;
        }

        // mpi.js/mpiHelpers.js (Cardinal Commerce) — documentação oficial:
        // docs.cielo.com.br/gateway/docs, Scripts/V3.
        $mpi_v3_base_url = $this->test_mode === TRUE
            ? 'https://mpisandbox.braspag.com.br/Scripts/V3/'
            : 'https://mpi.braspag.com.br/Scripts/V3/';

        wp_register_script('wc-braspag-mpi-v3-helpers', $mpi_v3_base_url . 'mpiHelpers.js', array(), '', true);
        wp_enqueue_script('wc-braspag-mpi-v3-helpers');

        wp_register_script('wc-braspag-mpi-v3', $mpi_v3_base_url . 'mpi.js', array('wc-braspag-mpi-v3-helpers'), '', true);
        wp_enqueue_script('wc-braspag-mpi-v3');

        wp_register_script(
            'wc-braspag-auth3ds-v3',
            plugins_url('assets/js/braspag-auth3ds-v3.js', WC_BRASPAG_MAIN_FILE),
            array('wc-braspag-mpi-v3', 'wc-braspag-mpi-v3-helpers', 'wc-braspag', 'jquery'),
            WC_BRASPAG_VERSION,
            true
        );
        wp_enqueue_script('wc-braspag-auth3ds-v3');

        // Otimizadores como o Cloudflare Rocket Loader convertem scripts para
        // execução assíncrona própria, o que não preserva a ordem de
        // dependências declarada acima. `data-cfasync="false"` faz esses
        // handles serem ignorados por ele e carregados normalmente.
        add_filter('script_loader_tag', array($this, 'disable_cfasync_for_auth3ds20_scripts'), 10, 2);

        wp_localize_script(
            'wc-braspag-auth3ds-v3',
            'braspag_auth3ds_v3_params',
            apply_filters(
                'wc_gateway_braspag_pagador_auth3ds20_params',
                array(
                    'ajaxUrl' => admin_url('admin-ajax.php'),
                    'initNonce' => wp_create_nonce(WC_Braspag_Mpi_V3_Ajax::NONCE_ACTION),
                    'enrollNonce' => wp_create_nonce(WC_Braspag_Mpi_V3_Ajax::NONCE_ACTION),
                    'validateNonce' => wp_create_nonce(WC_Braspag_Mpi_V3_Ajax::NONCE_ACTION),
                    'isTestEnvironment' => $this->test_mode,
                )
            )
        );
    }

    /**
     * @param string $tag
     * @param string $handle
     * @return string
     */
    public function disable_cfasync_for_auth3ds20_scripts($tag, $handle)
    {
        $handles = array(
            'wc-braspag-mpi-v3-helpers',
            'wc-braspag-mpi-v3',
            'wc-braspag-auth3ds-v3',
        );

        if (in_array($handle, $handles, TRUE) === FALSE) {
            return $tag;
        }

        return str_replace(' src=', ' data-cfasync="false" src=', $tag);
    }

    /**
     * Carrega o logger cliente no checkout se logging estiver habilitado.
     * Captura eventos console.log/error/warn relacionados a MPI/3DS e os envia ao log do servidor.
     *
     * @return void
     */
    public function maybe_enqueue_client_logger()
    {
        if (is_checkout() === FALSE) {
            return;
        }

        if (WC_Braspag_Logger::is_logging_enabled() === FALSE) {
            return;
        }

        wp_register_script('wc-braspag-client-logger', plugins_url('assets/js/braspag-client-logger.js', WC_BRASPAG_MAIN_FILE), array(), WC_BRASPAG_VERSION, true);
        wp_enqueue_script('wc-braspag-client-logger');

        wp_localize_script('wc-braspag-client-logger', 'wc_braspag_client_log_params', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce(WC_Braspag_Client_Logger::NONCE_ACTION),
        ));
    }

    /**
     * @return bool|void
     */
    public function process_admin_options()
    {
        // Load all old values before the new settings get saved.
        $old_merchant_id = $this->get_option('merchant_id');
        $old_merchant_key = $this->get_option('merchant_key');

        parent::process_admin_options();

        // Load all old values after the new settings have been saved.
        $new_merchant_id = $this->get_option('merchant_id');
        $new_merchant_key = $this->get_option('merchant_key');

        // Checks whether a value has transitioned from a non-empty value to a new one.
        $has_changed = function ($old_value, $new_value) {
            return !empty($old_value) && ($old_value !== $new_value);
        };

        // Look for updates.
        if (
            $has_changed($old_merchant_id, $new_merchant_id)
            || $has_changed($old_merchant_key, $new_merchant_key)
        ) {
            update_option('wc_braspag_show_changed_keys_notice', 'yes');
        }

        // 3DS e SilentOrderPost (SOP) são mutuamente exclusivos: o MPI v3 não
        // funciona em conjunto com o SOP. Este método é compartilhado pelas
        // três telas de settings (geral, cartão de crédito e cartão de
        // débito), então a regra correta depende de qual delas está sendo
        // salva no momento ($this->id).
        $this->enforce_sop_3ds_mutual_exclusivity();

        // Roda DEPOIS da regra SOP×3DS: se aquela desligou o 3DS do débito
        // (porque o SOP está ativo), esta desliga o próprio débito, já que
        // débito sem 3DS não é uma configuração válida.
        $this->enforce_3ds_required_on_debit();
    }

    /**
     * Débito exige autenticação: "Todas as transações de débito devem ser
     * autenticadas por exigência dos bancos emissores e bandeiras"
     * (docs.cielo.com.br/ecommerce-cielo/docs/cartão-de-debito).
     *
     * Sem esta regra era possível manter o gateway de débito habilitado com
     * o 3DS desligado, e as transações seguiam sem autenticação — com
     * `Authenticate = false` e sem `ExternalAuthentication`, exatamente o
     * que o log de 26/09 mostrou no pedido 240. Como a configuração é
     * inválida na origem, o save é recusado: o débito volta para
     * desabilitado e o admin recebe o motivo.
     *
     * @return void
     */
    protected function enforce_3ds_required_on_debit()
    {
        if ('braspag_debitcard' !== $this->id) {
            return;
        }

        if ('yes' !== $this->get_option('enabled')) {
            return;
        }

        if ('yes' === $this->get_option('auth3ds20_mpi_is_active')) {
            return;
        }

        $this->update_option('enabled', 'no');

        if (class_exists('WC_Admin_Settings')) {
            WC_Admin_Settings::add_error(
                __('O Cartão de Débito não pôde ser habilitado porque a autenticação 3DS está desativada. Todas as transações de débito devem ser autenticadas, por exigência dos bancos emissores e das bandeiras — habilite o 3DS nesta mesma tela antes de habilitar o Cartão de Débito.', 'woocommerce-braspag')
            );
        }
    }

    /**
     * Garante, no momento do save (independente de UI/JS), que SOP e 3DS
     * nunca fiquem ambos habilitados ao mesmo tempo. Esta é a garantia real
     * (server-side) do bloqueio; o JS de admin é apenas UX.
     *
     * @return void
     */
    protected function enforce_sop_3ds_mutual_exclusivity()
    {
        if ('braspag' === $this->id) {
            $this->prevent_sop_enabled_with_active_3ds();
            return;
        }

        if (in_array($this->id, array('braspag_creditcard', 'braspag_debitcard'), true)) {
            $this->prevent_3ds_enabled_with_active_sop();
        }
    }

    /**
     * Chamado ao salvar a tela geral (braspag_settings). Se o usuário tentou
     * habilitar o SOP enquanto o 3DS (crédito ou débito) já está ativo,
     * força o SOP de volta para 'no' e registra um erro no admin.
     *
     * @return void
     */
    protected function prevent_sop_enabled_with_active_3ds()
    {
        if ('yes' !== $this->get_option('silentpost_enabled')) {
            return;
        }

        if (!$this->is_any_auth3ds20_active()) {
            return;
        }

        $this->update_option('silentpost_enabled', 'no');

        if (class_exists('WC_Admin_Settings')) {
            WC_Admin_Settings::add_error(
                __('O SilentOrderPost não pôde ser habilitado porque o 3DS está ativo (Cartão de Crédito ou Débito). O 3DS não funciona em conjunto com o SilentOrderPost — desative o 3DS antes de habilitar o SilentOrderPost, ou desative o SilentOrderPost antes de habilitar o 3DS.', 'woocommerce-braspag')
            );
        }
    }

    /**
     * Chamado ao salvar a tela de Cartão de Crédito ou Cartão de Débito. Se
     * o usuário tentou habilitar o 3DS enquanto o SOP já está ativo, força o
     * 3DS de volta para 'no' e registra um erro no admin.
     *
     * @return void
     */
    protected function prevent_3ds_enabled_with_active_sop()
    {
        if ('yes' !== $this->get_option('auth3ds20_mpi_is_active')) {
            return;
        }

        if ('yes' !== $this->get_silentpost_enabled_option()) {
            return;
        }

        $this->update_option('auth3ds20_mpi_is_active', 'no');

        if (class_exists('WC_Admin_Settings')) {
            WC_Admin_Settings::add_error(
                __('O 3DS não pôde ser habilitado porque o SilentOrderPost está ativo. O 3DS não funciona em conjunto com o SilentOrderPost — desative o SilentOrderPost antes de habilitar o 3DS, ou desative o 3DS antes de habilitar o SilentOrderPost.', 'woocommerce-braspag')
            );
        }
    }

    /**
     * @return bool True se o 3DS está ativo no cartão de crédito ou no cartão de débito.
     */
    protected function is_any_auth3ds20_active()
    {
        $credit_settings = get_option('woocommerce_braspag_creditcard_settings', array());
        $debit_settings = get_option('woocommerce_braspag_debitcard_settings', array());

        $credit_active = isset($credit_settings['auth3ds20_mpi_is_active']) && 'yes' === $credit_settings['auth3ds20_mpi_is_active'];
        $debit_active = isset($debit_settings['auth3ds20_mpi_is_active']) && 'yes' === $debit_settings['auth3ds20_mpi_is_active'];

        return $credit_active || $debit_active;
    }

    /**
     * @return string O valor salvo de silentpost_enabled na tela geral (braspag).
     */
    protected function get_silentpost_enabled_option()
    {
        $general_settings = get_option('woocommerce_braspag_settings', array());

        return isset($general_settings['silentpost_enabled']) ? $general_settings['silentpost_enabled'] : 'no';
    }

    /**
     * Bandeira enviada pelo checkout; se vier vazia, deduz pelo número do cartão.
     *
     * @param WC_Checkout $checkout
     * @param string $prefix `braspag_creditcard` ou `braspag_debitcard`.
     * @return string
     */
    public function get_checkout_card_brand($checkout, $prefix)
    {
        $brand = (string) $checkout->get_value($prefix . '-card-type');

        if ('' !== $brand) {
            return $brand;
        }

        return WC_Braspag_Card_Brand::detect($checkout->get_value($prefix . '-card-number'));
    }

    /**
     * Impede o envio ao Pagador de uma venda sem bandeira ou sem provider
     * (recusada lá com "[129] Affiliation not found").
     *
     * @throws WC_Braspag_Exception
     */
    public function assert_card_brand_and_provider($brand, $provider)
    {
        if ('' !== (string) $brand && '' !== (string) $provider) {
            return;
        }

        throw new WC_Braspag_Exception(
            "Bandeira/provider não identificados. Brand: '{$brand}' | Provider: '{$provider}'",
            __('Não foi possível identificar a bandeira do cartão ou ela não é aceita. Confira o número ou use outro cartão.', 'woocommerce-braspag')
        );
    }

    /**
     * @param $card_type
     * @param $testMode
     * @return mixed|string
     */
    public function get_braspag_payment_provider($card_type, $testMode)
    {
        $provider = '';

        if ($testMode) {
            return 'Simulado';
        }

        if (empty($provider)) {
            $availableTypes = $this->get_available_payment_types_options();

            foreach ($availableTypes as $key => $availableType) {
                $typeDetail = explode("-", $key);
                if (isset($typeDetail[1]) && $typeDetail[1] == $card_type) {
                    return $typeDetail[0];
                }
            }
        }

        return '';
    }

    /**
     * @param $order
     * @return array
     */
    public function get_customer_identity_data($order)
    {
        $personType = (string) $order->get_meta('_billing_persontype'); // '1' = PF, '2' = PJ (padrão plugins BR)
        $cpf = preg_replace('/\D+/', '', (string) $order->get_meta('_billing_cpf'));
        $cnpj = preg_replace('/\D+/', '', (string) $order->get_meta('_billing_cnpj'));

        if ($personType === '1' || (!$personType && $cpf)) {
            return ['type' => 'CPF', 'value' => $cpf ?: ''];
        }

        if ($personType === '2' || (!$personType && $cnpj)) {
            return ['type' => 'CNPJ', 'value' => $cnpj ?: ''];
        }

        // Fallbacks (outros plugins/temas costumam usar)
        $doc = (string) $order->get_meta('_billing_cpf_cnpj');
        if ($doc === '') {
            $doc = (string) $order->get_meta('_billing_document');
        }
        $doc = preg_replace('/\D+/', '', $doc);

        if ($doc !== '') {
            $type = (strlen($doc) === 11) ? 'CPF' : ((strlen($doc) === 14) ? 'CNPJ' : '');
            return ['type' => $type, 'value' => $doc];
        }

        // Padrão: array vazio (nunca string)
        return ['type' => '', 'value' => ''];
    }

    /**
     * @param $order
     * @return string
     */
    public function get_customer_birthdate_data($order)
    {
        if ('' === $order->get_meta('_billing_birthdate')) {
            return '';
        }

        return $order->get_meta('_billing_birthdate');
    }

    /**
     * @param $order
     * @return array
     */
    public function get_braspag_pagador_request_customer_data($order)
    {
        $customer_identity_data = $this->get_customer_identity_data($order);

        $billing_address = $order->get_address('billing');
        $shipping_address = $order->get_address('shipping');

        $identity = preg_replace('/\D+/', '', isset($customer_identity_data['value']) ? $customer_identity_data['value'] : '');
        $identityType = isset($customer_identity_data['type']) ? $customer_identity_data['type'] : '';

        return [
            "Name" => $order->get_formatted_billing_full_name(),
            "Email" => $order->get_billing_email(),
            "Phone" => preg_replace('/\D+/', '', $order->get_billing_phone()),
            "Identity" => $identity,
            "IdentityType" => $identityType,
            "Address" => [
                "Street" => $order->get_billing_address_1(),
                "Number" => $billing_address['number'],
                "Complement" => $billing_address['address_2'],
                "ZipCode" => $billing_address['postcode'],
                "City" => $billing_address['city'],
                "State" => $billing_address['state'],
                "Country" => $billing_address['country'] == 'BR' ? 'BRA' : '',
                "District" => $billing_address['neighborhood']
            ],
            "DeliveryAddress" => [
                "Street" => $order->get_shipping_address_1(),
                "Number" => $shipping_address['number'],
                "Complement" => $shipping_address['address_2'],
                "ZipCode" => $shipping_address['postcode'],
                "City" => $shipping_address['city'],
                "State" => $shipping_address['state'],
                "Country" => $shipping_address['country'] == 'BR' ? 'BRA' : '',
                "District" => $shipping_address['neighborhood']
            ]
        ];
    }

    /**
     * @param $payment_method
     * @param $order
     * @param $checkout
     * @param $cart
     * @return mixed|void
     */
    public function get_braspag_pagador_request_payment_data($payment_method, $order, $checkout, $cart)
    {
        return apply_filters("wc_gateway_braspag_pagador_{$payment_method}_request_payment_builder", [], $order, $checkout, $cart);
    }

    /**
     * @param $payment_method
     * @param $order
     * @param $default_request_params
     * @return mixed|void
     */
    public function braspag_pagador_request_builder($payment_method, $order, $default_request_params)
    {
        $checkout = WC()->checkout();
        $cart = WC()->cart;

        $request = [
            "MerchantOrderId" => $order->get_id(),
            "Customer" => $this->get_braspag_pagador_request_customer_data($order),
            "Payment" => $this->get_braspag_pagador_request_payment_data($payment_method, $order, $checkout, $cart)
        ];

        return apply_filters('wc_gateway_braspag_pagador_request_builder', $request, $order, $default_request_params);
    }

    /**
     * @param $order
     * @return array
     */
    public function complete_free_order($order)
    {
        // Remove cart.
        WC()->cart->empty_cart();

        $order->payment_complete();

        // Return thank you page redirect.
        return array(
            'result' => 'success',
            'redirect' => $this->get_return_url($order),
        );
    }

    /**
     * @param $response
     * @param $order
     * @param array $options
     * @throws WC_Braspag_Exception
     */
    public function process_pagador_response($response, $order, $options = array())
    {
        WC_Braspag_Logger::log('Processing response: ' . print_r($response, true));

        do_action('wc_gateway_braspag_pagador_process_response_before', $response, $order);

        $order_id = WC_Braspag_Helper::is_wc_lt('3.0') ? $order->id : $order->get_id();
        $captured = ((isset($response->body->Payment->Capture) && $response->body->Payment->Capture)) || ($this->antifraud_enabled && in_array($response->body->Payment->Status, ['2'])) ? 'yes' : 'no';

        if ($this->antifraud_enabled && isset($response->body->Payment->FraudAnalysis)) {
            $this->antifraud_status = $response->body->Payment->FraudAnalysis->Status;
        }

        // Store charge data.
        WC_Braspag_Helper::is_wc_lt('3.0') ? $order = wc_get_order($order_id, '_braspag_charge_captured', $captured) : $order->update_meta_data('_braspag_charge_captured', $captured);

        if ('yes' === $captured) {
            if (in_array($response->body->Payment->Status, ['2', '20'])) {
                $order->payment_complete($response->body->Payment->PaymentId);

                /* translators: transaction id */
                $message = sprintf(__('Braspag charge complete (Charge ID: %s)', 'woocommerce-braspag'), $response->body->Payment->PaymentId);
                $order->add_order_note($message);
            } elseif (in_array($response->body->Payment->Status, ['0', '3', '13'])) {
                /* translators: transaction id */
                $order->update_status('antifraud_reject_order_status', sprintf(__('Braspag charge pending (Charge ID: %s).', 'woocommerce-braspag'), $response->body->Payment->PaymentId));

                $reason_message = $response->body->Payment->ReasonMessage ?? '';
                $fraud_status_description = $response->body->Payment->FraudAnalysis->StatusDescription ?? '';

                // Status 0/3/13 cobre tanto recusa do provedor quanto aborto pela
                // antifraude (Cybersource etc.) — casos distintos, sem ProviderReturnCode/
                // Message quando é a antifraude que aborta (ReasonMessage=AbortedByFraud).
                // Mostrar o motivo real evita "Payment processing failed. | () -  (Cod. )."
                // vazio e sem sentido para o cliente.
                if (empty($fraud_status_description) === FALSE || strpos($reason_message, 'Fraud') !== FALSE) {
                    $localized_message = sprintf(
                        __('Payment blocked by fraud analysis. | %s (%s).', 'woocommerce-braspag'),
                        $fraud_status_description,
                        $reason_message
                    );
                } else {
                    $velocityStatus = $response->body->Payment->VelocityAnalysis->ResultMessage ?? '';
                    $velocity = ($velocityStatus == 'Reject') ? 'VelocityAnalysis' : '';
                    $provider_return_message = $response->body->Payment->ProviderReturnMessage ?? '';
                    $provider_return_code = $response->body->Payment->ProviderReturnCode ?? '';
                    $localized_message = sprintf(__('Payment processing failed. | (%s) -', 'woocommerce-braspag'), $velocity) . " " . $provider_return_message . " (Cod. " . $provider_return_code . ").";
                }

                $order->add_order_note($localized_message);
                throw new WC_Braspag_Exception(print_r($response, true), $localized_message);
            }
        } else {
            if (in_array($response->body->Payment->Status, ['1', '20'])) {

                WC_Braspag_Helper::is_wc_lt('3.0') ? $order = wc_get_order($order_id, '_transaction_id', $response->body->Payment->PaymentId) : $order->set_transaction_id($response->body->Payment->PaymentId);

                $payment_status = 'on-hold';

                if ($this->antifraud_enabled && isset($response->body->Payment->FraudAnalysis)) {
                    $this->antifraud_status = $response->body->Payment->FraudAnalysis->Status;

                    switch ($this->antifraud_status) {
                        case '2':
                            if (isset($options['antifraud_reject_order_status']) && !empty($options['antifraud_reject_order_status'])) {
                                $payment_status = $options['antifraud_reject_order_status'];
                            }
                            break;
                        case '3':
                            if (isset($options['antifraud_review_order_status']) && !empty($options['antifraud_review_order_status'])) {
                                $payment_status = $options['antifraud_review_order_status'];
                            }
                            break;
                    }
                }

                /* translators: transaction id */
                $order->update_status($payment_status, sprintf(__('Braspag charge authorized (Charge ID: %s). Process order to take payment, or cancel to remove the pre-authorization.', 'woocommerce-braspag'), $response->body->Payment->PaymentId));

            } elseif (in_array($response->body->Payment->Status, ['12'])) {

                WC_Braspag_Helper::is_wc_lt('3.0') ? $order = wc_get_order($order_id, '_transaction_id', $response->body->Payment->PaymentId) : $order->set_transaction_id($response->body->Payment->PaymentId);

                /* translators: transaction id */
                $order->update_status('pending', sprintf(__('Braspag charge pending (Charge ID: %s).', 'woocommerce-braspag'), $response->body->Payment->PaymentId));
            } elseif (in_array($response->body->Payment->Status, ['0', '3'])) {

                WC_Braspag_Helper::is_wc_lt('3.0') ? update_post_meta($order_id, '_transaction_id', $response->body->Payment->PaymentId) : $order->set_transaction_id($response->body->Payment->PaymentId);

                /* translators: transaction id */
                $order->update_status('antifraud_reject_order_status', sprintf(__('Braspag charge pending (Charge ID: %s).', 'woocommerce-braspag'), $response->body->Payment->PaymentId));
                $velocityStatus = $response->body->Payment->VelocityAnalysis->ResultMessage;
                $velocity = ($velocityStatus == 'Reject') ? 'VelocityAnalysis' : '';
                $localized_message = __('Payment processing failed.' . "{$velocity}", 'woocommerce-braspag') . " " . $response->body->Payment->ProviderReturnMessage . " (Cod. " . $response->body->Payment->ProviderReturnCode . ").";
                $order->add_order_note($localized_message);
                throw new WC_Braspag_Exception(print_r($response, true), $localized_message);
            } else {
                $velocityStatus = $response->body->Payment->VelocityAnalysis->ResultMessage;
                $velocity = ($velocityStatus == 'Reject') ? 'VelocityAnalysis' : '';
                $localized_message = __('Payment processing failed.' . "{$velocity}", 'woocommerce-braspag') . " " . $response->body->Payment->ProviderReturnMessage . " (Cod. " . $response->body->Payment->ProviderReturnCode . ").";
                $order->add_order_note($localized_message);
                throw new WC_Braspag_Exception(print_r($response, true), $localized_message);
            }
        }

        $order->set_transaction_id($response->body->Payment->PaymentId);

        if (is_callable(array($order, 'save'))) {
            $order->save();
        }

        do_action('wc_gateway_braspag_pagador_process_response_after', $response, $order);

        return $response;
    }

    /**
     * @param $user_id
     * @param $load_address
     */
    public function show_update_card_notice($user_id, $load_address)
    {
        if ('billing' !== $load_address) {
            return;
        }

        if (is_admin() || ! function_exists('wc_add_notice')) {
            return;
        }

        /* translators: 1) Opening anchor tag 2) closing anchor tag */
        wc_add_notice(sprintf(__('If your billing address has been changed for saved payment methods, be sure to remove any %1$ssaved payment methods%2$s on file and re-add them.', 'woocommerce-braspag'), '<a href="' . esc_url(wc_get_endpoint_url('payment-methods')) . '" class="wc-braspag-update-card-notice" style="text-decoration:underline;">', '</a>'), 'notice');
    }

    /**
     * @param $response
     * @return mixed
     */
    public function get_localized_error_message_from_response($response)
    {
        $localized_messages = WC_Braspag_Helper::get_localized_messages();

        // Forma legada: objeto `error` com type/code/message. O Pagador nunca
        // devolveu isso — só chega aqui via filtro de terceiros —, mas era a
        // ÚNICA forma que este método lia. Com o formato real, `$response->error`
        // é inexistente e o PHP 8 emitia warnings ("Undefined property
        // stdClass::$error", "Attempt to read property on null") que vazavam
        // como HTML na resposta JSON do checkout, com a mensagem saindo vazia
        // (`{"result":"failure","messages":""}`).
        if (is_object($response) && isset($response->error) && is_object($response->error)) {
            $type = isset($response->error->type) ? $response->error->type : '';
            $code = isset($response->error->code) ? $response->error->code : '';
            $message = isset($response->error->message) ? $response->error->message : '';

            if ('card_error' === $type) {
                return isset($localized_messages[$code]) ? $localized_messages[$code] : $message;
            }

            return isset($localized_messages[$type]) ? $localized_messages[$type] : $message;
        }

        // Forma real do Pagador: em resposta não-2xx, prepare_response() move
        // o corpo decodificado para `errors` — uma lista de {Code, Message}.
        $errors = is_object($response) && isset($response->errors) ? $response->errors : null;
        $messages = WC_Braspag_Pagador_API::extract_error_messages($errors);

        if (!empty($messages)) {
            return implode(' ', $messages);
        }

        return $localized_messages['invalid_request_error'];
    }

    /**
     * @param $response
     * @param $order
     * @param string $localized_message
     * @throws WC_Braspag_Exception
     */
    public function throw_localized_message($response, $order = null, $localized_message = '')
    {
        if (!empty($response)) {
            $localized_message = $this->get_localized_error_message_from_response($response);
        }

        if ($order) {
            $order->add_order_note($localized_message);
        }

        throw new WC_Braspag_Exception(print_r($response, true), $localized_message);
    }

    /**
     * @param $response
     * @param $order
     * @param $retry
     * @param $previous_error
     * @param $use_order_source
     * @return array|void
     * @throws WC_Braspag_Exception
     */
    public function retry_after_error($response, $order, $retry, $previous_error, $use_order_source)
    {
        if (!$retry) {
            $localized_message = __('Sorry, we are unable to process your payment at this time. Please retry later.', 'woocommerce-braspag');
            $order->add_order_note($localized_message);
            throw new WC_Braspag_Exception(print_r($response, true), $localized_message); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.
        }

        // Don't do anymore retries after this.
        if (5 <= $this->retry_interval) {
            return $this->process_payment($order->get_id(), false, $response->errors, $previous_error);
        }

        sleep($this->retry_interval);
        $this->retry_interval++;

        return $this->process_payment($order->get_id(), true, $response->error, $previous_error, $use_order_source);
    }
}