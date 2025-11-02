<?php
/**
 * Plugin Name: Clube do Casal de Divi
 * Description: Sistema de assinantes, ofertas e cupons de desconto do Clube do Casal de Divi.
 * Version: 1.2.1
 * Author: O Casal de Divi
 */

if (!defined('ABSPATH')) exit;

class CCD_Clube_Plugin {

    const ROLE_SUBSCRIBER = 'cd_assinante';
    const ROLE_PARTNER    = 'cd_parceiro';
    const OPT_REDEEM_PIN  = 'ccd_redeem_pin';

    public function __construct() {
        // Lifecycle
        register_activation_hook(__FILE__,  [$this, 'activate']);
        register_deactivation_hook(__FILE__,[$this, 'deactivate']);

        // Inicialização
        add_action('init', [$this, 'register_post_types']);
        add_action('init', [$this, 'ensure_required_pages']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);

        // Shortcodes
        add_shortcode('cd_cadastro_assinante', [$this, 'shortcode_register']);
        add_shortcode('cd_club_dashboard', [$this, 'shortcode_dashboard']);
        add_shortcode('cd_verificar_cupom', [$this, 'shortcode_verify_coupon']);
        add_shortcode('cd_resgatar_cupom', [$this, 'shortcode_redeem']);

        // Ações públicas
        add_action('admin_post_nopriv_ccd_register_user', [$this, 'handle_register_user']);
        add_action('admin_post_ccd_register_user', [$this, 'handle_register_user']);
        add_action('admin_post_ccd_gerar_cupom', [$this, 'handle_generate_coupon']);
        add_action('admin_post_ccd_redeem_coupon', [$this, 'handle_redeem_coupon']);

        // Admin
        add_action('admin_menu', [$this, 'admin_menu']);
    }

    /** ─────────── Ativação e Desativação ─────────── */
    public function activate() {
        add_role(self::ROLE_SUBSCRIBER, 'Assinante do Clube', ['read' => true]);
        add_role(self::ROLE_PARTNER, 'Parceiro do Clube', ['read' => true]);
        if (!get_option(self::OPT_REDEEM_PIN)) update_option(self::OPT_REDEEM_PIN, '1234');
        $this->register_post_types();
        $this->ensure_required_pages();
        flush_rewrite_rules();
    }

    public function deactivate() {
        flush_rewrite_rules();
    }

    /** ─────────── Custom Post Types ─────────── */
    public function register_post_types() {
        register_post_type('ccd_offer', [
            'labels' => [
                'name' => 'Ofertas do Clube',
                'singular_name' => 'Oferta',
                'add_new_item' => 'Adicionar nova oferta',
                'edit_item' => 'Editar oferta'
            ],
            'public' => true,
            'show_ui' => true,
            'supports' => ['title', 'editor', 'thumbnail'],
            'menu_icon' => 'dashicons-tickets-alt',
            'menu_position' => 5
        ]);

        register_post_type('ccd_coupon', [
            'labels' => ['name' => 'Cupons Gerados', 'singular_name' => 'Cupom'],
            'public' => false,
            'show_ui' => true,
            'supports' => ['title'],
            'show_in_menu' => 'edit.php?post_type=ccd_offer',
        ]);

        // Metadados
        $meta_fields_offer = [
            'ccd_discount_type', 'ccd_discount_value', 'ccd_valid_from', 'ccd_valid_until',
            'ccd_limit_per_user', 'ccd_total_limit', 'ccd_termos'
        ];
        foreach ($meta_fields_offer as $field) {
            register_post_meta('ccd_offer', $field, ['show_in_rest' => true, 'single' => true, 'type' => 'string']);
        }

        $meta_fields_coupon = [
            'ccd_coupon_code', 'ccd_coupon_user', 'ccd_coupon_offer', 'ccd_coupon_status',
            'ccd_coupon_redeemed_at', 'ccd_coupon_expires_at'
        ];
        foreach ($meta_fields_coupon as $field) {
            register_post_meta('ccd_coupon', $field, ['show_in_rest' => true, 'single' => true, 'type' => 'string']);
        }
    }

    /** ─────────── Assets (CSS e JS) ─────────── */
    public function enqueue_assets() {
        wp_enqueue_style('ccd-style', plugins_url('assets/clube-casal-de-divi.css', __FILE__), [], '1.2.1');
    }

    /** ─────────── Páginas do Plugin ─────────── */
    private function create_page_if_missing($title, $slug, $content) {
        $page = get_page_by_path($slug);
        if (!$page) {
            wp_insert_post([
                'post_title'   => $title,
                'post_name'    => $slug,
                'post_content' => $content,
                'post_status'  => 'publish',
                'post_type'    => 'page'
            ]);
        }
    }

    public function ensure_required_pages() {
        $this->create_page_if_missing('Clube do Casal', 'clube', '[cd_club_dashboard]');
        $this->create_page_if_missing('Verificar Cupom', 'verificar-cupom', '[cd_verificar_cupom]');
        $this->create_page_if_missing('Resgatar Cupom', 'resgatar-cupom', '[cd_resgatar_cupom]');
    }

    
    /** ─────────── Cadastro de Assinantes ─────────── */
    public function shortcode_register() {
        $ok   = isset($_GET['cadastro']) && $_GET['cadastro'] === 'ok';
        $fail = isset($_GET['cadastro']) && $_GET['cadastro'] === 'fail';
        $msg  = isset($_GET['msg']) ? sanitize_text_field($_GET['msg']) : '';

        ob_start();
        echo '<div class="ccd-wrapper ccd-register">';
        echo '<h3>Cadastre-se no Clube do Casal de Divi</h3>';
        echo '<p class="subtitle">Faça parte do Clube e aproveite descontos exclusivos em bares e restaurantes!</p>';

        if ($ok) {
            echo '<div class="ccd-success">✅ Cadastro realizado com sucesso! Redirecionando para o Clube...</div>';
            echo '<audio autoplay><source src="https://actions.google.com/sounds/v1/cartoon/clang_and_wobble.ogg" type="audio/ogg"></audio>';
            echo '<script>setTimeout(()=>{window.location.href="'.esc_url(home_url('/clube')).'";},3000);</script>';
        } elseif ($fail) {
            echo '<div class="ccd-error">❌ '.esc_html($msg ?: 'Erro no cadastro. Verifique os dados e tente novamente.').'</div>';
        }

        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="ccd-form">
            <input type="hidden" name="action" value="ccd_register_user">
            
            <label class="required">Nome Completo
                <input type="text" name="nome" required>
            </label>
            <label class="required">CPF
                <input type="text" name="cpf" maxlength="14" required>
            </label>
            <label class="required">Data de Nascimento
                <input type="date" name="nascimento" required>
            </label>
            <label class="required">Rua
                <input type="text" name="rua" required>
            </label>
            <label class="required">Número
                <input type="text" name="numero" required>
            </label>
            <label class="required">Bairro
                <input type="text" name="bairro" required>
            </label>
            <label class="required">Cidade
                <input type="text" name="cidade" required>
            </label>
            <label class="required">Estado
                <select name="estado" required>
                    <option value="">Selecione</option>
                    <?php
                    $ufs = ['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG','PA','PB','PR','PE','PI','RJ','RN','RS','RO','RR','SC','SP','SE','TO'];
                    foreach ($ufs as $uf) echo '<option value="'.$uf.'">'.$uf.'</option>';
                    ?>
                </select>
            </label>
            <label class="required">País
                <input type="text" name="pais" value="Brasil" required>
            </label>
            <label>CEP
                <input type="text" name="cep">
            </label>
            <label class="required">WhatsApp
                <input type="text" name="whatsapp" required placeholder="(00) 00000-0000">
            </label>
            <label>Perfil no Instagram
                <input type="text" name="instagram" placeholder="@seuusuario">
            </label>
            <label class="required">E-mail
                <input type="email" name="email" required>
            </label>
            <label class="required">Senha
                <input type="password" name="senha" required>
            </label>
            <label class="required">Confirmar Senha
                <input type="password" name="senha2" required>
            </label>
            <button type="submit" class="ccd-btn" style="grid-column:1/-1;">Cadastrar</button>
        </form>
        <?php
        echo '</div>';
        return ob_get_clean();
    }

    /** ─────────── Processamento do Cadastro ─────────── */
    public function handle_register_user() {
        $ref = wp_get_referer() ?: home_url('/cadastro');
        $fail = function($m) use ($ref){ wp_safe_redirect(add_query_arg(['cadastro'=>'fail','msg'=>$m], $ref)); exit; };

        $fields = [
            'nome','cpf','nascimento','rua','numero','bairro','cidade','estado','pais','cep',
            'whatsapp','instagram','email','senha','senha2'
        ];
        $data = [];
        foreach ($fields as $f) $data[$f] = sanitize_text_field($_POST[$f] ?? '');

        if (!$data['nome'] || !$data['cpf'] || !$data['nascimento'] ||
            !$data['rua'] || !$data['numero'] || !$data['bairro'] ||
            !$data['cidade'] || !$data['estado'] || !$data['pais'] ||
            !$data['whatsapp'] || !$data['email'] || !$data['senha'] || !$data['senha2']) {
            $fail('Preencha todos os campos obrigatórios.');
        }

        if ($data['senha'] !== $data['senha2']) $fail('As senhas não conferem.');
        if (!is_email($data['email'])) $fail('E-mail inválido.');
        if (email_exists($data['email'])) $fail('E-mail já cadastrado.');

        $cpf = preg_replace('/\D/','',$data['cpf']);
        if (strlen($cpf) != 11) $fail('CPF inválido.');

        $uid = wp_insert_user([
            'user_login' => $data['email'],
            'user_email' => $data['email'],
            'user_pass'  => $data['senha'],
            'display_name' => $data['nome'],
            'role' => self::ROLE_SUBSCRIBER
        ]);

        if (is_wp_error($uid)) $fail('Erro ao criar usuário.');

        // salva metadados
        foreach ($data as $k => $v) {
            if (in_array($k, ['senha','senha2'])) continue;
            update_user_meta($uid, 'ccd_'.$k, $v);
        }

        wp_set_current_user($uid);
        wp_set_auth_cookie($uid);
        wp_safe_redirect(home_url('/clube'));
        exit;
    }

    
        /** ─────────── Função utilitária para formatar datas ─────────── */
    private function formatar_data($data) {
        if (!$data) return '';
        $ts = strtotime($data);
        return date_i18n('d/m/Y', $ts);
    }

    /** ─────────── Dashboard do Clube ─────────── */
    public function shortcode_dashboard() {
        if (!is_user_logged_in()) {
            return '<div class="ccd-wrapper"><div class="ccd-error">Área exclusiva para assinantes. <a href="'.esc_url(home_url('/cadastro')).'">Cadastre-se</a> para participar do Clube.</div></div>';
        }

        $uid = get_current_user_id();
        $hoje = date('Y-m-d');
        ob_start();

        echo '<div class="ccd-wrapper">';
        echo '<h3>🎉 Bem-vindo ao Clube do Casal de Divi</h3>';
        echo '<p class="subtitle">Aqui você encontra as ofertas e acompanha seus cupons.</p>';

        /** ==== OFERTAS DISPONÍVEIS ==== **/
        echo '<section><h3>Ofertas disponíveis</h3><div class="ccd-offers">';
        $offers = get_posts(['post_type'=>'ccd_offer','posts_per_page'=>-1,'post_status'=>'publish','orderby'=>'date','order'=>'DESC']);

        foreach ($offers as $of) {
            $vf = get_post_meta($of->ID, 'ccd_valid_from', true);
            $vu = get_post_meta($of->ID, 'ccd_valid_until', true);
            if (($vf && $hoje < $vf) || ($vu && $hoje > $vu)) continue;

            $limite_user = (int)(get_post_meta($of->ID,'ccd_limit_per_user',true) ?: 1);
            $limite_total = (int)(get_post_meta($of->ID,'ccd_total_limit',true) ?: 0);

            $cupons_user = new WP_Query([
                'post_type'=>'ccd_coupon','post_status'=>'publish','author'=>$uid,
                'meta_query'=>[['key'=>'ccd_coupon_offer','value'=>$of->ID]]
            ]);
            $user_gerados = $cupons_user->found_posts; wp_reset_postdata();

            $cupons_totais = new WP_Query([
                'post_type'=>'ccd_coupon','post_status'=>'publish',
                'meta_query'=>[['key'=>'ccd_coupon_offer','value'=>$of->ID]]
            ]);
            $total_gerados = $cupons_totais->found_posts; wp_reset_postdata();

            $pode_gerar = ($user_gerados < $limite_user) && (!$limite_total || $total_gerados < $limite_total);

            echo '<article class="ccd-card">';
            if (has_post_thumbnail($of->ID))
                echo get_the_post_thumbnail($of->ID,'medium',['style'=>'border-radius:12px;margin-bottom:10px']);
            echo '<h4>'.esc_html(get_the_title($of->ID)).'</h4>';

            $tipo = get_post_meta($of->ID,'ccd_discount_type',true) ?: 'percent';
            $valor = get_post_meta($of->ID,'ccd_discount_value',true);
            $txt = ($tipo=='percent' ? $valor.'%' : 'R$ '.number_format((float)$valor,2,',','.'));
            echo '<p><strong>Desconto:</strong> '.esc_html($txt).'</p>';
            echo '<p class="ccd-muted">Válido: '.$this->formatar_data($vf).' até '.$this->formatar_data($vu).'</p>';

            echo '<div style="display:flex;align-items:center;justify-content:space-between;gap:10px;">';
            if ($pode_gerar) {
                $nonce = wp_create_nonce('ccd_generate_'.$of->ID);
                echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
                echo '<input type="hidden" name="action" value="ccd_gerar_cupom">';
                echo '<input type="hidden" name="offer_id" value="'.(int)$of->ID.'">';
                echo '<input type="hidden" name="_wpnonce" value="'.$nonce.'">';
                echo '<button type="submit" class="ccd-btn">Gerar cupom</button>';
                echo '</form>';
            } else {
                echo '<span class="ccd-badge ccd-badge-muted">Limite atingido</span>';
            }
            echo '<span class="ccd-muted">'.$user_gerados.' / '.$limite_user.' por usuário</span>';
            echo '</div>';

            $termos = get_post_meta($of->ID,'ccd_termos',true);
            if ($termos)
                echo '<details style="margin-top:10px"><summary>Regras</summary><div>'.wpautop(esc_html($termos)).'</div></details>';

            echo '</article>';
        }
        echo '</div></section>';

        /** ==== MEUS CUPONS ==== **/
        echo '<section style="margin-top:28px"><h3>Meus Cupons</h3>';
        $coupons = get_posts([
            'post_type'=>'ccd_coupon','posts_per_page'=>50,'author'=>$uid,
            'post_status'=>'publish','orderby'=>'date','order'=>'DESC'
        ]);

        if (!$coupons) {
            echo '<p class="ccd-muted">Você ainda não gerou cupons.</p>';
        } else {
            echo '<div class="ccd-offers">';
            foreach ($coupons as $c) {
                $code = get_post_meta($c->ID,'ccd_coupon_code',true);
                $oid  = (int)get_post_meta($c->ID,'ccd_coupon_offer',true);
                $st   = get_post_meta($c->ID,'ccd_coupon_status',true) ?: 'emitido';
                $exp  = get_post_meta($c->ID,'ccd_coupon_expires_at',true);
                $ot   = $oid ? get_the_title($oid) : 'Oferta';
                $resg = get_post_meta($c->ID,'ccd_coupon_redeemed_at',true);

                $valido = ($st==='emitido') && (!$exp || $hoje <= $exp);
                $cls = $valido ? 'cupom-disponivel' : 'cupom-indisponivel';

                echo '<article class="ccd-card '.$cls.'">';
                echo '<h4>'.esc_html($ot).'</h4>';
                echo '<p><strong>Código:</strong> <code>'.esc_html($code).'</code></p>';
                echo '<p><strong>Status:</strong> '.esc_html(ucfirst($st)).'</p>';
                if ($resg)
                    echo '<p class="ccd-muted">Resgatado em: '.$this->formatar_data($resg).'</p>';
                if ($exp)
                    echo '<p class="ccd-muted">Validade: '.$this->formatar_data($exp).'</p>';
                echo '</article>';
            }
            echo '</div>';
        }

        echo '</section></div>';
        return ob_get_clean();
    }

    /** ─────────── Geração de Cupons ─────────── */
    public function handle_generate_coupon() {
        if (!is_user_logged_in()) wp_die('Faça login para gerar cupons.');

        $offer_id = isset($_POST['offer_id']) ? (int)$_POST['offer_id'] : 0;
        if (!$offer_id || !wp_verify_nonce($_POST['_wpnonce'] ?? '', 'ccd_generate_'.$offer_id))
            wp_die('Requisição inválida.');

        $uid = get_current_user_id();
        $hoje = date('Y-m-d');
        $vf = get_post_meta($offer_id,'ccd_valid_from',true);
        $vu = get_post_meta($offer_id,'ccd_valid_until',true);
        if (($vf && $hoje < $vf) || ($vu && $hoje > $vu)) wp_die('Oferta fora da validade.');

        $code = strtoupper(wp_generate_password(8,false,false));
        $cid = wp_insert_post([
            'post_type'=>'ccd_coupon',
            'post_status'=>'publish',
            'post_title'=>'Cupom '.$code,
            'post_author'=>$uid
        ]);

        update_post_meta($cid,'ccd_coupon_code',$code);
        update_post_meta($cid,'ccd_coupon_user',$uid);
        update_post_meta($cid,'ccd_coupon_offer',$offer_id);
        update_post_meta($cid,'ccd_coupon_status','emitido');
        update_post_meta($cid,'ccd_coupon_expires_at',$vu);

        wp_safe_redirect(home_url('/clube'));
        exit;
    }

    
    
        /** ─────────── Verificação Pública ─────────── */
    public function shortcode_verify_coupon() {
        $code = isset($_GET['code']) ? sanitize_text_field($_GET['code']) : '';
        ob_start();
        echo '<div class="ccd-wrapper"><h3>Verificação de Cupom</h3>';

        if (!$code) {
            echo '<div class="ccd-error">Informe um código válido na URL (?code=).</div></div>';
            return ob_get_clean();
        }

        $query = new WP_Query([
            'post_type'=>'ccd_coupon',
            'meta_query'=>[['key'=>'ccd_coupon_code','value'=>$code,'compare'=>'=']],
            'posts_per_page'=>1
        ]);
        if (!$query->have_posts()) {
            echo '<div class="ccd-error">Cupom não encontrado.</div></div>';
            return ob_get_clean();
        }

        $cupom = $query->posts[0];
        $status = get_post_meta($cupom->ID,'ccd_coupon_status',true);
        $expira = get_post_meta($cupom->ID,'ccd_coupon_expires_at',true);
        $resgatado = get_post_meta($cupom->ID,'ccd_coupon_redeemed_at',true);
        $oferta_id = get_post_meta($cupom->ID,'ccd_coupon_offer',true);
        $oferta_nome = $oferta_id ? get_the_title($oferta_id) : 'Oferta não identificada';

        $hoje = date('Y-m-d');
        $valido = ($status==='emitido') && (!$expira || $hoje <= $expira);

        if ($valido) {
            echo '<div class="ccd-success">✅ Cupom <strong>'.$code.'</strong> está <strong>VÁLIDO</strong>.</div>';
        } else {
            echo '<div class="ccd-error">❌ Cupom <strong>'.$code.'</strong> está <strong>INVÁLIDO</strong>.</div>';
        }

        echo '<p><strong>Oferta:</strong> '.esc_html($oferta_nome).'</p>';
        if ($expira) echo '<p><strong>Validade:</strong> '.$this->formatar_data($expira).'</p>';
        if ($resgatado) echo '<p><strong>Resgatado em:</strong> '.$this->formatar_data($resgatado).'</p>';

        echo '<p><a class="ccd-btn" href="'.esc_url(home_url('/clube')).'">Voltar ao Clube</a></p>';
        echo '</div>';
        return ob_get_clean();
    }

    /** ─────────── Página de Resgate (PIN) ─────────── */
    public function shortcode_redeem() {
        $ok   = (isset($_GET['redeem']) && $_GET['redeem']==='ok');
        $fail = (isset($_GET['redeem']) && $_GET['redeem']==='fail');
        $code = isset($_GET['code']) ? sanitize_text_field($_GET['code']) : '';
        ob_start();

        echo '<div class="ccd-wrapper"><h3>Resgatar Cupom</h3>';
        if ($ok) {
            echo '<div class="ccd-success">✅ Cupom '.$code.' validado com sucesso!</div>';
        } elseif ($fail) {
            echo '<div class="ccd-error">❌ Erro: PIN incorreto, código inválido ou já resgatado.</div>';
        }

        $nonce = wp_create_nonce('ccd_redeem_coupon');
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="display:flex;gap:10px;flex-wrap:wrap">';
        echo '<input type="hidden" name="action" value="ccd_redeem_coupon">';
        echo '<input type="hidden" name="_wpnonce" value="'.$nonce.'">';
        echo '<input type="text" name="code" placeholder="Código do cupom" required>';
        echo '<input type="password" name="pin" placeholder="PIN do parceiro" required>';
        echo '<button class="ccd-btn" type="submit">Validar</button>';
        echo '</form></div>';
        return ob_get_clean();
    }

    /** ─────────── Processa o Resgate ─────────── */
    public function handle_redeem_coupon() {
        if (!wp_verify_nonce($_POST['_wpnonce'] ?? '', 'ccd_redeem_coupon')) wp_die('Requisição inválida.');

        $code = sanitize_text_field($_POST['code'] ?? '');
        $pin  = sanitize_text_field($_POST['pin'] ?? '');
        $pin_config = get_option(self::OPT_REDEEM_PIN, '1234');

        $ref = wp_get_referer() ?: home_url('/resgatar-cupom');
        if ($pin !== $pin_config) {
            wp_safe_redirect(add_query_arg(['redeem'=>'fail'], $ref));
            exit;
        }

        $cupom = new WP_Query([
            'post_type'=>'ccd_coupon',
            'meta_query'=>[['key'=>'ccd_coupon_code','value'=>$code]],
            'posts_per_page'=>1
        ]);

        if (!$cupom->have_posts()) {
            wp_safe_redirect(add_query_arg(['redeem'=>'fail'], $ref)); exit;
        }

        $post = $cupom->posts[0];
        $status = get_post_meta($post->ID,'ccd_coupon_status',true);
        $expira = get_post_meta($post->ID,'ccd_coupon_expires_at',true);
        $hoje = date('Y-m-d');

        if ($status==='resgatado' || ($expira && $hoje > $expira)) {
            wp_safe_redirect(add_query_arg(['redeem'=>'fail'], $ref)); exit;
        }

        update_post_meta($post->ID,'ccd_coupon_status','resgatado');
        update_post_meta($post->ID,'ccd_coupon_redeemed_at', current_time('mysql'));

        wp_safe_redirect(add_query_arg(['redeem'=>'ok','code'=>$code], $ref));
        exit;
    }

    /** ─────────── Painel de Configurações + Assinantes ─────────── */
    public function admin_menu() {
        add_menu_page(
            'Clube do Casal', 'Clube do Casal',
            'manage_options', 'ccd-menu', [$this, 'admin_dashboard'],
            'dashicons-heart', 5
        );

        add_submenu_page('ccd-menu','Assinantes do Clube','Assinantes do Clube','manage_options','ccd-assinantes',[$this,'admin_assinantes']);
        add_submenu_page('ccd-menu','Configurações do Clube','Configurações','manage_options','ccd-config',[$this,'admin_config']);
    }

    /** Página inicial do menu (atalho simples) */
    public function admin_dashboard() {
        echo '<div class="wrap"><h1>Clube do Casal</h1>';
        echo '<p>Gerencie suas ofertas, cupons e assinantes do Clube do Casal de Divi.</p>';
        echo '<ul>
            <li><a href="edit.php?post_type=ccd_offer">➤ Ofertas do Clube</a></li>
            <li><a href="edit.php?post_type=ccd_coupon">➤ Cupons Gerados</a></li>
            <li><a href="admin.php?page=ccd-assinantes">➤ Assinantes do Clube</a></li>
        </ul></div>';
    }

    /** Página de listagem dos assinantes */
    public function admin_assinantes() {
        echo '<div class="wrap"><h1>Assinantes do Clube</h1>';
        $users = get_users(['role'=>self::ROLE_SUBSCRIBER]);
        if (!$users) {
            echo '<p>Nenhum assinante encontrado.</p></div>';
            return;
        }
        echo '<table class="widefat fixed striped"><thead><tr>
            <th>Nome</th><th>E-mail</th><th>CPF</th><th>Cidade</th><th>Estado</th><th>WhatsApp</th><th>Data de Cadastro</th>
        </tr></thead><tbody>';
        foreach ($users as $u) {
            $cpf = get_user_meta($u->ID,'ccd_cpf',true);
            $cidade = get_user_meta($u->ID,'ccd_cidade',true);
            $estado = get_user_meta($u->ID,'ccd_estado',true);
            $zap = get_user_meta($u->ID,'ccd_whatsapp',true);
            $data = $this->formatar_data($u->user_registered);
            echo "<tr>
                <td>{$u->display_name}</td>
                <td>{$u->user_email}</td>
                <td>{$cpf}</td>
                <td>{$cidade}</td>
                <td>{$estado}</td>
                <td>{$zap}</td>
                <td>{$data}</td>
            </tr>";
        }
        echo '</tbody></table></div>';
    }

    /** Configuração do PIN */
    public function admin_config() {
        if (isset($_POST['ccd_save']) && check_admin_referer('ccd_settings')) {
            $pin = sanitize_text_field($_POST['ccd_redeem_pin'] ?? '');
            if ($pin !== '') update_option(self::OPT_REDEEM_PIN, $pin);
            echo '<div class="updated"><p>PIN atualizado com sucesso.</p></div>';
        }

        $pin = get_option(self::OPT_REDEEM_PIN, '1234');
        echo '<div class="wrap"><h1>Configurações do Clube</h1>
            <form method="post">';
        wp_nonce_field('ccd_settings');
        echo '<table class="form-table">
            <tr><th><label>PIN de Resgate</label></th>
            <td><input type="text" name="ccd_redeem_pin" value="'.esc_attr($pin).'" />
            <p class="description">PIN usado na página /resgatar-cupom para validar cupons.</p></td></tr>
        </table>
        <p><button class="button button-primary" name="ccd_save" value="1">Salvar</button></p>
        </form></div>';
    }
    
}

new CCD_Clube_Plugin();
