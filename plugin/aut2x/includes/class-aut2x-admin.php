<?php
/**
 * Painel do Aut2x no wp-admin.
 */

defined( 'ABSPATH' ) || exit;

class Aut2x_Admin {

	const CAP = 'manage_options';

	private static $paginas = array(
		'aut2x'            => 'Painel',
		'aut2x-aplicacoes' => 'Aplicações',
		'aut2x-usuarios'   => 'Usuários',
		'aut2x-logs'       => 'Logs',
		'aut2x-testar'     => 'Testar API',
		'aut2x-config'     => 'Configurações',
	);

	public static function iniciar() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		foreach ( array( 'app_criar', 'app_editar', 'app_chave', 'app_revogar', 'app_ativa', 'usuario_criar', 'usuario_editar', 'usuario_excluir', 'testar', 'csv', 'config', 'admin_chave', 'admin_revogar' ) as $acao ) {
			add_action( 'admin_post_aut2x_' . $acao, array( __CLASS__, 'acao_' . $acao ) );
		}
		add_filter( 'plugin_action_links_' . plugin_basename( AUT2X_FILE ), array( __CLASS__, 'links_plugin' ) );
	}

	public static function links_plugin( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url( 'aut2x' ) ) . '">Painel</a>' );
		return $links;
	}

	public static function menu() {
		$icone = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><path fill="black" d="M15 4h34a11 11 0 0 1 11 11v34a11 11 0 0 1-11 11H15A11 11 0 0 1 4 49V15A11 11 0 0 1 15 4Zm13.4 13L17.6 44.7a3 3 0 0 0 5.6 2.2l2.3-6h13l2.3 6a3 3 0 0 0 5.6-2.2L35.6 17a3 3 0 0 0-2.8-2h-1.6a3 3 0 0 0-2.8 2Zm-.6 18L32 24.3 36.2 35Z"/></svg>' );
		add_menu_page( 'Aut2x', 'Aut2x', self::CAP, 'aut2x', array( __CLASS__, 'pagina' ), $icone, 58 );
		foreach ( self::$paginas as $slug => $titulo ) {
			add_submenu_page( 'aut2x', $titulo . ' · Aut2x', $titulo, self::CAP, $slug, array( __CLASS__, 'pagina' ) );
		}
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'aut2x' ) ) {
			return;
		}
		wp_enqueue_style( 'aut2x-fontes', 'https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;700&family=Inter:wght@400;500;600&family=JetBrains+Mono:wght@400;500&display=swap', array(), null );
		wp_enqueue_style( 'aut2x-admin', AUT2X_URL . 'assets/admin.css', array(), AUT2X_VERSION );
		wp_enqueue_script( 'aut2x-admin', AUT2X_URL . 'assets/admin.js', array(), AUT2X_VERSION, true );
	}

	/* ---------------------------------------------------------------- util */

	private static function url( $pagina, $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => $pagina ), $args ), admin_url( 'admin.php' ) );
	}

	private static function exigir( $acao ) {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Acesso negado.', 403 );
		}
		check_admin_referer( 'aut2x_' . $acao );
	}

	private static function post( $k, $padrao = '' ) {
		return isset( $_POST[ $k ] ) ? wp_unslash( $_POST[ $k ] ) : $padrao; // phpcs:ignore
	}

	private static function get( $k, $padrao = '' ) {
		return isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : $padrao; // phpcs:ignore
	}

	private static function aviso( $tipo, $msg, $extra = array() ) {
		set_transient( 'aut2x_aviso_' . get_current_user_id(), array_merge( array( 'tipo' => $tipo, 'msg' => $msg ), $extra ), 300 );
	}

	private static function voltar( $pagina, $args = array() ) {
		wp_safe_redirect( self::url( $pagina, $args ) );
		exit;
	}

	private static function data( $mysql, $formato = 'd/m/Y H:i' ) {
		return $mysql ? get_date_from_gmt( $mysql, $formato ) : '—';
	}

	private static function form_ini( $acao, $classe = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="' . esc_attr( $classe ) . '">';
		echo '<input type="hidden" name="action" value="aut2x_' . esc_attr( $acao ) . '">';
		wp_nonce_field( 'aut2x_' . $acao );
	}

	private static function logo_svg( $classe = '' ) {
		return '<svg class="' . esc_attr( $classe ) . '" viewBox="0 0 64 64" role="img" aria-label="Logo Aut2x"><rect width="64" height="64" rx="15" fill="#111827"/><rect x=".75" y=".75" width="62.5" height="62.5" rx="14.25" fill="none" stroke="#fff" stroke-opacity=".08" stroke-width="1.5"/><path d="M17 46 29.2 16.5h5.6L47 46" fill="none" stroke="#F59E0B" stroke-width="6.2" stroke-linejoin="round" stroke-linecap="round"/><path d="M23.4 36.2h17.2" stroke="#F59E0B" stroke-width="5.4" stroke-linecap="round"/><text x="44.5" y="20.5" font-family="Space Grotesk,Inter,sans-serif" font-weight="700" font-size="11.5" fill="#fff" letter-spacing="-.3">2x</text><rect x="17" y="51.5" width="13" height="3.6" rx="1.8" fill="#F59E0B"/></svg>';
	}

	private static function ini( $nome ) {
		$p = preg_split( '/\s+/', trim( $nome ) );
		$s = mb_substr( $p[0], 0, 1 ) . ( isset( $p[1] ) ? mb_substr( $p[1], 0, 1 ) : mb_substr( $p[0], 1, 1 ) );
		return mb_strtoupper( $s );
	}

	private static function nf( $n ) {
		return number_format_i18n( (int) $n );
	}

	/* -------------------------------------------------------------- layout */

	public static function pagina() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Acesso negado.', 403 );
		}
		$atual = self::get( 'page', 'aut2x' );
		if ( ! isset( self::$paginas[ $atual ] ) ) {
			$atual = 'aut2x';
		}
		echo '<div class="wrap a2x"><h1 class="screen-reader-text">' . esc_html( self::$paginas[ $atual ] ) . ' · Aut2x</h1>';
		echo '<header class="a2x-top"><a class="a2x-wm" href="' . esc_url( self::url( 'aut2x' ) ) . '">' . self::logo_svg() . '<span>Aut<sup>2x</sup></span></a><nav>'; // phpcs:ignore
		foreach ( self::$paginas as $slug => $titulo ) {
			echo '<a href="' . esc_url( self::url( $slug ) ) . '"' . ( $slug === $atual ? ' class="on" aria-current="page"' : '' ) . '>' . esc_html( $titulo ) . '</a>';
		}
		echo '</nav></header>';
		self::mostrar_aviso();
		switch ( $atual ) {
			case 'aut2x-aplicacoes':
				self::tela_aplicacoes();
				break;
			case 'aut2x-usuarios':
				self::tela_usuarios();
				break;
			case 'aut2x-logs':
				self::tela_logs();
				break;
			case 'aut2x-testar':
				self::tela_testar();
				break;
			case 'aut2x-config':
				self::tela_config();
				break;
			default:
				self::tela_painel();
		}
		echo '</div>';
	}

	private static function mostrar_aviso() {
		$k = 'aut2x_aviso_' . get_current_user_id();
		$a = get_transient( $k );
		if ( ! $a ) {
			return;
		}
		delete_transient( $k );
		echo '<div class="a2x-aviso ' . esc_attr( $a['tipo'] ) . '" role="status"><p>' . esc_html( $a['msg'] ) . '</p>';
		if ( ! empty( $a['chave'] ) ) {
			echo '<div class="a2x-key nova"><code id="a2x-chave-nova">' . esc_html( $a['chave'] ) . '</code><button type="button" class="a2x-btn sm" data-copiar="#a2x-chave-nova">Copiar</button></div>';
			echo '<p class="a2x-hint">Esta é a única vez que a chave aparece. O Aut2x guarda apenas o hash dela.</p>';
		}
		echo '</div>';
	}

	private static function cabecalho( $titulo, $sub = '', $acao_html = '' ) {
		echo '<div class="a2x-head"><div><h2 class="a2x-h1">' . esc_html( $titulo ) . '</h2>';
		if ( $sub ) {
			echo '<p>' . wp_kses( $sub, array( 'code' => array(), 'b' => array() ) ) . '</p>';
		}
		echo '</div>' . $acao_html . '</div>'; // phpcs:ignore
	}

	private static function tag( $ok, $sim = 'Sucesso', $nao = 'Falha' ) {
		return $ok ? '<span class="a2x-tag ok">' . esc_html( $sim ) . '</span>' : '<span class="a2x-tag no">' . esc_html( $nao ) . '</span>';
	}

	private static function app_badge( $nome, $cor ) {
		if ( ! $nome ) {
			return '<span class="a2x-mut">—</span>';
		}
		return '<span class="a2x-appb"><i style="background:' . esc_attr( $cor ) . '"></i>' . esc_html( $nome ) . '</span>';
	}

	/* --------------------------------------------------------------- telas */

	private static function tela_painel() {
		$t7    = Aut2x_Core::totais_logs( array( 'dias' => 7 ) );
		$t1    = Aut2x_Core::totais_logs( array( 'dias' => 1 ) );
		$apps  = Aut2x_Core::resumo_por_app( 7 );
		$serie = Aut2x_Core::serie_diaria( 14 );
		$ativas = 0;
		$uativos = 0;
		foreach ( $apps as $a ) {
			$ativas  += (int) $a->ativa;
			$uativos += (int) $a->usuarios_ativos;
		}
		$tot7 = $t7['sucesso'] + $t7['falha'];
		$taxa = $tot7 ? round( 100 * $t7['sucesso'] / $tot7, 1 ) : 0;

		self::cabecalho( 'Painel', 'Resumo das tentativas de login dos últimos 7 dias.', '<a class="a2x-btn pri" href="' . esc_url( self::url( 'aut2x-testar' ) ) . '">Testar a API</a>' );

		echo '<div class="a2x-grid kpis">';
		self::kpi( self::nf( $t1['sucesso'] + $t1['falha'] ), 'Tentativas nas últimas 24 h', self::nf( $t1['falha'] ) . ' falhas' );
		self::kpi( number_format_i18n( $taxa, 1 ) . '%', 'Taxa de sucesso em 7 dias', self::nf( $tot7 ) . ' tentativas' );
		self::kpi( self::nf( $t7['usuarios'] ), 'Usuários que entraram em 7 dias', self::nf( $uativos ) . ' ativos no total' );
		self::kpi( self::nf( $ativas ), 'Aplicações ativas', self::nf( count( $apps ) ) . ' cadastradas' );
		echo '</div>';

		$max = 1;
		foreach ( $serie as $d ) {
			$max = max( $max, $d['ok'] + $d['falha'] );
		}
		echo '<div class="a2x-grid two"><div class="a2x-card"><div class="a2x-row"><h2>Tentativas por dia</h2><div class="a2x-leg"><span style="--c:#111827">Sucesso</span><span style="--c:#F59E0B">Falha</span></div></div><div class="a2x-chart">';
		foreach ( $serie as $d ) {
			$rot = date_i18n( 'd/m', strtotime( $d['dia'] ) );
			echo '<div class="col" data-t="' . esc_attr( $rot . ': ' . $d['ok'] . ' ok, ' . $d['falha'] . ' falhas' ) . '" title="' . esc_attr( $rot . ': ' . $d['ok'] . ' ok, ' . $d['falha'] . ' falhas' ) . '"><i class="s" style="height:' . esc_attr( round( 100 * $d['ok'] / $max, 2 ) ) . '%"></i><i class="f" style="height:' . esc_attr( round( 100 * $d['falha'] / $max, 2 ) ) . '%"></i></div>';
		}
		echo '</div><div class="a2x-xl">';
		foreach ( $serie as $i => $d ) {
			echo '<span>' . ( 0 === $i % 2 || 13 === $i ? esc_html( date_i18n( 'd/m', strtotime( $d['dia'] ) ) ) : '' ) . '</span>';
		}
		echo '</div></div>';

		echo '<div class="a2x-card"><div class="a2x-row"><h2>Por aplicação</h2><a class="a2x-hint" href="' . esc_url( self::url( 'aut2x-logs' ) ) . '">ver logs</a></div><div class="a2x-list">';
		if ( ! $apps ) {
			echo '<p class="a2x-empty">Nenhuma aplicação ainda. <a href="' . esc_url( self::url( 'aut2x-aplicacoes' ) ) . '">Cadastre a primeira</a>.</p>';
		}
		foreach ( $apps as $a ) {
			$tot = (int) $a->ok + (int) $a->falha;
			$pct = $tot ? round( 100 * $a->ok / $tot ) : 0;
			echo '<div><div class="a2x-row"><a href="' . esc_url( self::url( 'aut2x-logs', array( 'app' => $a->slug ) ) ) . '">' . self::app_badge( $a->nome, $a->cor ) . '</a><span class="a2x-hint">' . esc_html( self::nf( $tot ) ) . ' tentativas · ' . esc_html( $pct ) . '% ok</span></div><div class="a2x-bar"><i style="width:' . esc_attr( $pct ) . '%"></i></div></div>'; // phpcs:ignore
		}
		echo '</div></div></div>';

		list( $falhas ) = Aut2x_Core::consultar_logs( array( 'resultado' => '0', 'dias' => 7 ), 8 );
		echo '<div class="a2x-card" style="margin-top:16px"><div class="a2x-row"><h2>Falhas recentes</h2><a class="a2x-hint" href="' . esc_url( self::url( 'aut2x-logs', array( 'resultado' => '0' ) ) ) . '">ver todas</a></div>';
		self::tabela_logs( $falhas, false );
		echo '</div>';
	}

	private static function kpi( $n, $l, $d ) {
		echo '<div class="a2x-card kpi"><div class="n">' . esc_html( $n ) . '</div><div class="l">' . esc_html( $l ) . '</div><div class="d">' . esc_html( $d ) . '</div></div>';
	}

	private static function tela_aplicacoes() {
		$apps   = Aut2x_Core::resumo_por_app( 7 );
		$editar = (int) self::get( 'editar', 0 );
		self::cabecalho( 'Aplicações', 'Cada aplicação tem sua própria chave de API. Ela é enviada no cabeçalho <code>X-Aut2x-Key</code> e só é exibida uma vez, ao ser gerada.', '<a class="a2x-btn pri" href="#a2x-nova-app">Nova aplicação</a>' );

		echo '<div class="a2x-grid apps">';
		foreach ( $apps as $a ) {
			$tem = ! empty( $a->chave_hash );
			echo '<div class="a2x-card app' . ( $a->ativa ? '' : ' off' ) . '">';
			echo '<h2><span class="a2x-ini" style="background:' . esc_attr( $a->cor ) . '">' . esc_html( self::ini( $a->nome ) ) . '</span><span>' . esc_html( $a->nome ) . '<small class="a2x-mono">' . esc_html( $a->slug ) . '</small></span></h2>';
			echo '<p class="a2x-hint">' . esc_html( $a->descricao ? $a->descricao : 'Sem descrição' ) . '</p>';
			echo '<div class="a2x-key"><code>' . ( $tem ? 'a2x_••••••••••••' . esc_html( $a->chave_fim ) : 'Sem chave: chamadas recusadas' ) . '</code>' . ( $a->ativa ? ( $tem ? '<span class="a2x-tag ok">Ativa</span>' : '<span class="a2x-tag no">Revogada</span>' ) : '<span class="a2x-tag mu">Aplicação desativada</span>' ) . '</div>';
			echo '<p class="a2x-hint">' . ( $tem ? 'Chave gerada em ' . esc_html( self::data( $a->chave_criada_em, 'd/m/Y' ) ) : 'Gere uma nova chave para voltar a aceitar logins.' ) . '</p>';
			echo '<div class="a2x-stats"><div><b>' . esc_html( self::nf( $a->usuarios_ativos ) ) . '</b><span>usuários ativos</span></div><div><b>' . esc_html( self::nf( $a->ok ) ) . '</b><span>logins em 7 dias</span></div><div><b>' . esc_html( self::nf( $a->falha ) ) . '</b><span>falhas em 7 dias</span></div></div>';
			echo '<div class="a2x-acts">';
			self::form_ini( 'app_chave', 'inl' );
			echo '<input type="hidden" name="id" value="' . esc_attr( $a->id ) . '"><button class="a2x-btn sm" data-confirmar="' . esc_attr( $tem ? 'Gerar nova chave para ' . $a->nome . '? A chave atual deixa de funcionar na hora.' : 'Gerar uma chave para ' . $a->nome . '?' ) . '">' . ( $tem ? 'Gerar nova chave' : 'Gerar chave' ) . '</button></form>';
			if ( $tem ) {
				self::form_ini( 'app_revogar', 'inl' );
				echo '<input type="hidden" name="id" value="' . esc_attr( $a->id ) . '"><button class="a2x-btn sm dan" data-confirmar="' . esc_attr( 'Revogar a chave de ' . $a->nome . '? Todas as chamadas passam a ser recusadas com erro 403 até que uma nova chave seja gerada.' ) . '">Revogar</button></form>';
			}
			echo '<a class="a2x-btn sm" href="' . esc_url( self::url( 'aut2x-aplicacoes', array( 'editar' => $a->id ) ) . '#a2x-edit' ) . '">Editar</a>';
			echo '<a class="a2x-btn sm" href="' . esc_url( self::url( 'aut2x-usuarios', array( 'app' => $a->slug ) ) ) . '">Usuários</a>';
			echo '<a class="a2x-btn sm" href="' . esc_url( self::url( 'aut2x-logs', array( 'app' => $a->slug ) ) ) . '">Logs</a>';
			echo '</div></div>';
		}
		if ( ! $apps ) {
			echo '<div class="a2x-card a2x-empty">Nenhuma aplicação cadastrada ainda.</div>';
		}
		echo '</div>';

		$app = $editar ? Aut2x_Core::obter_app( $editar ) : null;
		if ( $app ) {
			echo '<div class="a2x-card a2x-form" id="a2x-edit" style="margin-top:20px"><h2>Editar ' . esc_html( $app->nome ) . '</h2>';
			self::form_ini( 'app_editar' );
			echo '<input type="hidden" name="id" value="' . esc_attr( $app->id ) . '">';
			self::campos_app( $app );
			echo '<label class="a2x-chk"><input type="checkbox" name="ativa" value="1"' . checked( $app->ativa, 1, false ) . '> Aplicação ativa (desmarque para recusar todos os logins dela)</label>';
			echo '<div class="a2x-acts"><a class="a2x-btn" href="' . esc_url( self::url( 'aut2x-aplicacoes' ) ) . '">Cancelar</a><button class="a2x-btn pri">Salvar</button></div></form></div>';
		}

		echo '<div class="a2x-card a2x-form" id="a2x-nova-app" style="margin-top:20px"><h2>Nova aplicação</h2><p class="a2x-hint">A chave de API é gerada na hora e aparece uma única vez. Guarde-a na configuração do servidor da aplicação.</p>';
		self::form_ini( 'app_criar' );
		self::campos_app( null );
		echo '<div class="a2x-acts"><button class="a2x-btn pri">Criar aplicação e gerar chave</button></div></form></div>';
	}

	private static function campos_app( $app ) {
		echo '<div class="a2x-fields">';
		echo '<div class="a2x-field"><label for="a2x-nome">Nome</label><input id="a2x-nome" name="nome" required maxlength="100" value="' . esc_attr( $app ? $app->nome : '' ) . '" placeholder="ex.: Interpres"></div>';
		if ( ! $app ) {
			echo '<div class="a2x-field"><label for="a2x-slug">Identificador (opcional)</label><input id="a2x-slug" name="slug" maxlength="60" pattern="[a-z0-9-]+" placeholder="gerado a partir do nome"><span class="a2x-hint">Letras minúsculas, números e hífens. Não muda depois.</span></div>';
		}
		echo '<div class="a2x-field"><label for="a2x-desc">Descrição</label><input id="a2x-desc" name="descricao" maxlength="255" value="' . esc_attr( $app ? $app->descricao : '' ) . '"></div>';
		echo '<div class="a2x-field sm"><label for="a2x-cor">Cor</label><input id="a2x-cor" type="color" name="cor" value="' . esc_attr( $app ? $app->cor : Aut2x_Core::CORES[ count( Aut2x_Core::listar_apps() ) % count( Aut2x_Core::CORES ) ] ) . '"></div>';
		echo '</div>';
	}

	private static function chips( $pagina, $atual, $extra = array(), $rotulo_todos = 'Todas' ) {
		echo '<div class="a2x-chips">';
		echo '<a class="a2x-chip' . ( '' === $atual ? ' on' : '' ) . '" href="' . esc_url( self::url( $pagina, $extra ) ) . '">' . esc_html( $rotulo_todos ) . '</a>';
		foreach ( Aut2x_Core::listar_apps() as $a ) {
			echo '<a class="a2x-chip' . ( $a->slug === $atual ? ' on' : '' ) . '" href="' . esc_url( self::url( $pagina, array_merge( $extra, array( 'app' => $a->slug ) ) ) ) . '">' . esc_html( $a->nome ) . '</a>';
		}
		echo '</div>';
	}

	private static function tela_usuarios() {
		$slug  = self::get( 'app' );
		$app   = $slug ? Aut2x_Core::obter_app( $slug ) : null;
		$busca = self::get( 'busca' );
		$ativo = self::get( 'ativo' );
		$pag   = max( 1, (int) self::get( 'pg', 1 ) );
		$por   = 50;
		$apps  = Aut2x_Core::listar_apps();

		self::cabecalho( 'Usuários', 'O nome de usuário é único dentro de cada aplicação. O mesmo nome pode existir em aplicações diferentes, com senhas independentes.', $apps ? '<a class="a2x-btn pri" href="#a2x-novo-user">Novo usuário</a>' : '' );
		if ( ! $apps ) {
			echo '<div class="a2x-card a2x-empty">Cadastre uma <a href="' . esc_url( self::url( 'aut2x-aplicacoes' ) ) . '">aplicação</a> antes de criar usuários.</div>';
			return;
		}
		self::chips( 'aut2x-usuarios', $app ? $app->slug : '', array(), 'Todas as aplicações' );

		echo '<form class="a2x-bar2" method="get"><input type="hidden" name="page" value="aut2x-usuarios">';
		if ( $app ) {
			echo '<input type="hidden" name="app" value="' . esc_attr( $app->slug ) . '">';
		}
		echo '<div class="a2x-field"><label for="a2x-ub">Buscar</label><input id="a2x-ub" name="busca" value="' . esc_attr( $busca ) . '" placeholder="Nome de usuário"></div>';
		echo '<div class="a2x-field sm"><label for="a2x-us">Situação</label><select id="a2x-us" name="ativo"><option value="">Todos</option><option value="1"' . selected( $ativo, '1', false ) . '>Ativos</option><option value="0"' . selected( $ativo, '0', false ) . '>Inativos</option></select></div>';
		echo '<button class="a2x-btn">Filtrar</button></form>';

		list( $linhas, $total ) = Aut2x_Core::listar_usuarios(
			array(
				'app_id' => $app ? $app->id : 0,
				'busca'  => $busca,
				'ativo'  => $ativo,
				'limite' => $por,
				'offset' => ( $pag - 1 ) * $por,
			)
		);

		echo '<div class="a2x-tw"><table class="a2x-t"><thead><tr><th>Usuário</th><th>Aplicação</th><th>Situação</th><th>Criado em</th><th>Último acesso</th><th>Ações</th></tr></thead><tbody>';
		if ( ! $linhas ) {
			echo '<tr><td colspan="6" class="a2x-empty">Nenhum usuário encontrado.</td></tr>';
		}
		foreach ( $linhas as $u ) {
			echo '<tr><td data-l="Usuário"><b class="a2x-mono">' . esc_html( $u->usuario ) . '</b></td><td data-l="Aplicação">' . self::app_badge( $u->app_nome, $u->app_cor ) . '</td><td data-l="Situação">' . self::tag( $u->ativo, 'Ativo', 'Inativo' ) . '</td><td data-l="Criado em" class="nw">' . esc_html( self::data( $u->criado_em, 'd/m/Y' ) ) . '</td><td data-l="Último acesso" class="nw">' . esc_html( self::data( $u->ultimo_acesso ) ) . '</td><td data-l="Ações"><div class="a2x-acts">'; // phpcs:ignore
			echo '<details class="a2x-pop"><summary class="a2x-btn sm">Alterar senha</summary><div>';
			self::form_ini( 'usuario_editar' );
			echo '<input type="hidden" name="id" value="' . esc_attr( $u->id ) . '"><label for="a2x-s' . esc_attr( $u->id ) . '">Nova senha para ' . esc_html( $u->usuario ) . '</label><div class="a2x-pw"><input id="a2x-s' . esc_attr( $u->id ) . '" type="text" name="senha" minlength="8" maxlength="200" required autocomplete="new-password"><button type="button" class="a2x-btn sm" data-gerar="#a2x-s' . esc_attr( $u->id ) . '">Gerar</button></div><button class="a2x-btn pri sm">Salvar senha</button></form></div></details>';
			self::form_ini( 'usuario_editar', 'inl' );
			echo '<input type="hidden" name="id" value="' . esc_attr( $u->id ) . '"><input type="hidden" name="ativo" value="' . ( $u->ativo ? '0' : '1' ) . '"><button class="a2x-btn sm">' . ( $u->ativo ? 'Desativar' : 'Ativar' ) . '</button></form>';
			self::form_ini( 'usuario_excluir', 'inl' );
			echo '<input type="hidden" name="id" value="' . esc_attr( $u->id ) . '"><button class="a2x-btn sm dan" data-confirmar="' . esc_attr( 'Excluir ' . $u->usuario . ' de ' . $u->app_nome . '? Isso não pode ser desfeito. Para só bloquear o acesso, use Desativar.' ) . '">Excluir</button></form>';
			echo '</div></td></tr>';
		}
		echo '</tbody></table></div>';
		self::paginacao( 'aut2x-usuarios', array_filter( array( 'app' => $app ? $app->slug : '', 'busca' => $busca, 'ativo' => $ativo ), 'strlen' ), $pag, $por, $total );

		echo '<div class="a2x-card a2x-form" id="a2x-novo-user" style="margin-top:20px"><h2>Novo usuário</h2>';
		self::form_ini( 'usuario_criar' );
		echo '<div class="a2x-fields"><div class="a2x-field"><label for="a2x-napp">Aplicação</label><select id="a2x-napp" name="app_id" required>';
		foreach ( $apps as $a ) {
			echo '<option value="' . esc_attr( $a->id ) . '"' . selected( $app && (int) $app->id === (int) $a->id, true, false ) . '>' . esc_html( $a->nome ) . ( $a->ativa ? '' : ' (desativada)' ) . '</option>';
		}
		echo '</select></div><div class="a2x-field"><label for="a2x-nu">Nome de usuário</label><input id="a2x-nu" name="usuario" required maxlength="60" pattern="[A-Za-z0-9][A-Za-z0-9._@\-]{1,59}" autocomplete="off" placeholder="ex.: maria.souza"><span class="a2x-hint">Sem acentos nem espaços. Gravado em minúsculas.</span></div>';
		echo '<div class="a2x-field"><label for="a2x-ns">Senha inicial</label><div class="a2x-pw"><input id="a2x-ns" type="text" name="senha" required minlength="8" maxlength="200" autocomplete="new-password"><button type="button" class="a2x-btn sm" data-gerar="#a2x-ns">Gerar</button></div><span class="a2x-hint">Mínimo de 8 caracteres. Repasse ao usuário por um canal seguro.</span></div></div>';
		echo '<label class="a2x-chk"><input type="checkbox" name="ativo" value="1" checked> Ativo</label>';
		echo '<div class="a2x-acts"><button class="a2x-btn pri">Criar usuário</button></div></form></div>';
	}

	private static function paginacao( $pagina, $args, $pag, $por, $total ) {
		$ult = max( 1, (int) ceil( $total / $por ) );
		$ini = $total ? ( $pag - 1 ) * $por + 1 : 0;
		$fim = min( $total, $pag * $por );
		echo '<div class="a2x-pg"><span>' . esc_html( self::nf( $ini ) . '–' . self::nf( $fim ) . ' de ' . self::nf( $total ) ) . '</span><div class="a2x-acts">';
		echo $pag > 1 ? '<a class="a2x-btn sm" href="' . esc_url( self::url( $pagina, array_merge( $args, array( 'pg' => $pag - 1 ) ) ) ) . '">Anterior</a>' : '<span class="a2x-btn sm dis">Anterior</span>'; // phpcs:ignore
		echo $pag < $ult ? '<a class="a2x-btn sm" href="' . esc_url( self::url( $pagina, array_merge( $args, array( 'pg' => $pag + 1 ) ) ) ) . '">Próxima</a>' : '<span class="a2x-btn sm dis">Próxima</span>'; // phpcs:ignore
		echo '</div></div>';
	}

	private static function filtros_logs_get() {
		$slug = self::get( 'app' );
		$app  = $slug ? Aut2x_Core::obter_app( $slug ) : null;
		$dias = (int) self::get( 'dias', 7 );
		if ( ! in_array( $dias, array( 1, 7, 14, 30, 90, 365 ), true ) ) {
			$dias = 7;
		}
		$res = self::get( 'resultado' );
		return array(
			'app'   => $app,
			'f'     => array(
				'app_id'    => $app ? $app->id : 0,
				'resultado' => in_array( $res, array( '0', '1' ), true ) ? $res : '',
				'dias'      => $dias,
				'busca'     => self::get( 'busca' ),
			),
			'args'  => array_filter(
				array(
					'app'       => $app ? $app->slug : '',
					'resultado' => in_array( $res, array( '0', '1' ), true ) ? $res : '',
					'dias'      => (string) $dias,
					'busca'     => self::get( 'busca' ),
				),
				'strlen'
			),
		);
	}

	private static function tela_logs() {
		$x   = self::filtros_logs_get();
		$app = $x['app'];
		$f   = $x['f'];
		$pag = max( 1, (int) self::get( 'pg', 1 ) );
		$por = 50;

		$csv = wp_nonce_url( add_query_arg( array_merge( array( 'action' => 'aut2x_csv' ), $x['args'] ), admin_url( 'admin-post.php' ) ), 'aut2x_csv' );
		self::cabecalho(
			$app ? 'Logs de ' . $app->nome : 'Logs de autenticação',
			$app ? 'Tentativas de login recebidas com a chave de ' . $app->nome . '.' : 'Visão geral: todas as aplicações, inclusive chamadas com chave inválida e acessos à API de administração.',
			'<a class="a2x-btn" href="' . esc_url( $csv ) . '">Baixar CSV</a>'
		);
		self::chips( 'aut2x-logs', $app ? $app->slug : '', array_diff_key( $x['args'], array( 'app' => 1 ) ), 'Geral' );

		echo '<form class="a2x-bar2" method="get"><input type="hidden" name="page" value="aut2x-logs">';
		if ( $app ) {
			echo '<input type="hidden" name="app" value="' . esc_attr( $app->slug ) . '">';
		}
		echo '<div class="a2x-field sm"><label for="a2x-lr">Resultado</label><select id="a2x-lr" name="resultado"><option value="">Todos</option><option value="1"' . selected( $f['resultado'], '1', false ) . '>Sucesso</option><option value="0"' . selected( $f['resultado'], '0', false ) . '>Falha</option></select></div>';
		echo '<div class="a2x-field sm"><label for="a2x-lp">Período</label><select id="a2x-lp" name="dias">';
		foreach ( array( 1 => 'Últimas 24 horas', 7 => 'Últimos 7 dias', 14 => 'Últimos 14 dias', 30 => 'Últimos 30 dias', 90 => 'Últimos 90 dias', 365 => 'Último ano' ) as $d => $r ) {
			echo '<option value="' . esc_attr( $d ) . '"' . selected( $f['dias'], $d, false ) . '>' . esc_html( $r ) . '</option>';
		}
		echo '</select></div><div class="a2x-field"><label for="a2x-lb">Usuário ou IP</label><input id="a2x-lb" name="busca" value="' . esc_attr( $f['busca'] ) . '" placeholder="ex.: maria.souza ou 189.6"></div><button class="a2x-btn">Filtrar</button></form>';

		$tt  = Aut2x_Core::totais_logs( $f );
		$tot = $tt['sucesso'] + $tt['falha'];
		echo '<div class="a2x-grid kpis" style="margin-bottom:16px">';
		self::kpi( self::nf( $tot ), 'Tentativas no período', '' );
		self::kpi( self::nf( $tt['sucesso'] ), 'Sucessos', $tot ? number_format_i18n( 100 * $tt['sucesso'] / $tot, 1 ) . '%' : '' );
		self::kpi( self::nf( $tt['falha'] ), 'Falhas', $tot ? number_format_i18n( 100 * $tt['falha'] / $tot, 1 ) . '%' : '' );
		self::kpi( self::nf( $tt['usuarios'] ), 'Usuários distintos com sucesso', '' );
		echo '</div>';

		list( $linhas, $total ) = Aut2x_Core::consultar_logs( $f, $por, ( $pag - 1 ) * $por );
		self::tabela_logs( $linhas, true );
		self::paginacao( 'aut2x-logs', $x['args'], $pag, $por, $total );
	}

	private static function tabela_logs( $linhas, $com_resultado ) {
		$origens = array( 'api' => '', 'teste' => 'teste no painel', 'admin' => 'API de admin' );
		echo '<div class="a2x-tw"><table class="a2x-t"><thead><tr><th>Data e hora</th><th>Aplicação</th><th>Usuário</th>' . ( $com_resultado ? '<th>Resultado</th>' : '' ) . '<th>Motivo</th><th>IP</th></tr></thead><tbody>';
		if ( ! $linhas ) {
			echo '<tr><td colspan="6" class="a2x-empty">Nenhum registro no período.</td></tr>';
		}
		foreach ( $linhas as $l ) {
			$orig = isset( $origens[ $l->origem ] ) ? $origens[ $l->origem ] : $l->origem;
			echo '<tr><td data-l="Data e hora" class="nw">' . esc_html( self::data( $l->criado_em, 'd/m/Y H:i:s' ) ) . '</td><td data-l="Aplicação">' . self::app_badge( $l->app_nome, $l->app_cor ) . '</td><td data-l="Usuário" class="a2x-mono">' . esc_html( $l->usuario ) . '</td>'; // phpcs:ignore
			if ( $com_resultado ) {
				echo '<td data-l="Resultado">' . self::tag( $l->sucesso ) . '</td>'; // phpcs:ignore
			}
			echo '<td data-l="Motivo">' . esc_html( $l->motivo ? $l->motivo : '—' ) . ( $orig ? ' <span class="a2x-tag mu">' . esc_html( $orig ) . '</span>' : '' ) . '</td><td data-l="IP" class="a2x-mono nw">' . esc_html( $l->ip ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	private static function tela_testar() {
		$apps = Aut2x_Core::listar_apps();
		$url  = rest_url( 'aut2x/v1/login' );
		$k    = 'aut2x_teste_' . get_current_user_id();
		$res  = get_transient( $k );
		delete_transient( $k );
		$sel  = $res ? (int) $res['app_id'] : 0;
		$user = $res ? $res['usuario'] : '';

		self::cabecalho( 'Testar API', 'Simule a chamada que suas aplicações farão. O teste usa os usuários cadastrados e aparece nos logs marcado como "teste no painel". A chave não é enviada: o painel usa a aplicação escolhida.' );
		if ( ! $apps ) {
			echo '<div class="a2x-card a2x-empty">Cadastre uma <a href="' . esc_url( self::url( 'aut2x-aplicacoes' ) ) . '">aplicação</a> para testar.</div>';
			return;
		}
		echo '<div class="a2x-grid testg"><div class="a2x-card">';
		self::form_ini( 'testar' );
		echo '<div class="a2x-field"><label for="a2x-ta">Aplicação</label><select id="a2x-ta" name="app_id">';
		foreach ( $apps as $a ) {
			echo '<option value="' . esc_attr( $a->id ) . '"' . selected( $sel, (int) $a->id, false ) . '>' . esc_html( $a->nome ) . ( ! $a->ativa ? ' (desativada)' : ( empty( $a->chave_hash ) ? ' (chave revogada)' : '' ) ) . '</option>';
		}
		echo '</select></div><div class="a2x-field"><label for="a2x-tu">Usuário</label><input id="a2x-tu" name="usuario" value="' . esc_attr( $user ) . '" autocomplete="off"></div>';
		echo '<div class="a2x-field"><label for="a2x-tp">Senha</label><input id="a2x-tp" type="password" name="senha" autocomplete="off"></div>';
		echo '<button class="a2x-btn pri wide">Enviar requisição</button></form></div>';

		echo '<div class="a2x-card"><h2>Resposta</h2>';
		if ( $res ) {
			echo '<div class="a2x-resp">' . ( 200 === $res['status'] ? '<span class="a2x-tag ok">' : '<span class="a2x-tag no">' ) . esc_html( 'HTTP ' . $res['status'] ) . '</span>' . ( $res['motivo'] ? '<span class="a2x-hint">Motivo registrado no log: <b>' . esc_html( $res['motivo'] ) . '</b></span>' : '' ) . '</div>';
			echo '<pre class="a2x-pre">' . esc_html( wp_json_encode( $res['corpo'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) . '</pre>';
			echo '<p class="a2x-hint">A aplicação recebe só o corpo acima. O motivo real da falha fica apenas no log.</p>';
		} else {
			echo '<p class="a2x-hint">Envie a requisição para ver a resposta.</p>';
		}
		echo '</div></div>';

		$php = "<?php\n// config.php fora da pasta pública: define('AUT2X_KEY', 'a2x_...');\n\$ch = curl_init('$url');\ncurl_setopt_array(\$ch, [\n  CURLOPT_POST => true,\n  CURLOPT_RETURNTRANSFER => true,\n  CURLOPT_TIMEOUT => 10,\n  CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Aut2x-Key: ' . AUT2X_KEY],\n  CURLOPT_POSTFIELDS => json_encode(['usuario' => \$usuario, 'senha' => \$senha]),\n]);\n\$resp = json_decode(curl_exec(\$ch), true);\nif (!empty(\$resp['ok'])) {\n  // login aprovado\n}";
		$js  = "// Node 18+ (no servidor). A chave vem de process.env.AUT2X_KEY\nconst r = await fetch('$url', {\n  method: 'POST',\n  headers: { 'Content-Type': 'application/json', 'X-Aut2x-Key': process.env.AUT2X_KEY },\n  body: JSON.stringify({ usuario, senha }),\n});\nconst { ok } = await r.json();\nif (ok) {\n  // login aprovado\n}";
		$py  = "# pip install requests · a chave vem de os.environ[\"AUT2X_KEY\"]\nimport os, requests\nr = requests.post(\n    \"$url\",\n    json={\"usuario\": usuario, \"senha\": senha},\n    headers={\"X-Aut2x-Key\": os.environ[\"AUT2X_KEY\"]},\n    timeout=10,\n)\nif r.json().get(\"ok\"):\n    pass  # login aprovado";
		$sh  = "curl -X POST '$url' \\\n  -H 'Content-Type: application/json' \\\n  -H 'X-Aut2x-Key: a2x_...' \\\n  -d '{\"usuario\":\"maria.souza\",\"senha\":\"...\"}'";

		echo '<div class="a2x-card" style="margin-top:16px"><div class="a2x-row"><h2>Como chamar a partir da sua aplicação</h2><button type="button" class="a2x-btn sm" data-copiar=".a2x-snip:not([hidden])">Copiar</button></div>';
		echo '<p class="a2x-hint">Guarde a chave no servidor (arquivo de configuração ou variável de ambiente). Em apps só de navegador, chame o seu próprio back-end, que chama o Aut2x.</p>';
		echo '<div class="a2x-tabs" role="tablist"><button type="button" class="on" data-aba="php">PHP</button><button type="button" data-aba="js">JavaScript (Node)</button><button type="button" data-aba="py">Python</button><button type="button" data-aba="sh">curl</button></div>';
		foreach ( array( 'php' => $php, 'js' => $js, 'py' => $py, 'sh' => $sh ) as $id => $code ) {
			echo '<pre class="a2x-pre a2x-snip" data-aba="' . esc_attr( $id ) . '"' . ( 'php' === $id ? '' : ' hidden' ) . '>' . esc_html( $code ) . '</pre>';
		}
		echo '<table class="a2x-t a2x-codes" style="margin-top:14px"><thead><tr><th>Situação</th><th>Status</th><th>Corpo</th></tr></thead><tbody>';
		echo '<tr><td>Credenciais corretas</td><td>200</td><td><code>{"ok":true,"usuario":"…","aplicacao":"…","em":"…"}</code></td></tr>';
		echo '<tr><td>Chave ausente, inválida ou revogada, ou aplicação desativada</td><td>403</td><td><code>{"ok":false,"erro":"chave_invalida"}</code></td></tr>';
		echo '<tr><td>Usuário ou senha incorretos, usuário inativo</td><td>401</td><td><code>{"ok":false,"erro":"credenciais_invalidas"}</code></td></tr>';
		echo '<tr><td>Muitas falhas seguidas do mesmo usuário (15 min)</td><td>429</td><td><code>{"ok":false,"erro":"muitas_tentativas"}</code></td></tr>';
		echo '</tbody></table></div>';
	}

	private static function tela_config() {
		$fim     = get_option( 'aut2x_admin_chave_fim' );
		$criada  = get_option( 'aut2x_admin_chave_criada_em' );
		$base    = rest_url( 'aut2x/v1/' );
		self::cabecalho( 'Configurações', 'Chave da API de administração, proteção contra força bruta e retenção dos logs.' );

		echo '<div class="a2x-grid two"><div class="a2x-card"><h2>Chave de admin</h2><p class="a2x-hint">Permite gerir aplicações e usuários pela API <code>' . esc_html( $base ) . 'admin/…</code>, enviada no cabeçalho <code>X-Aut2x-Admin-Key</code>. Quem tem esta chave controla todos os usuários: guarde-a como uma senha.</p>';
		echo '<div class="a2x-key"><code>' . ( $fim ? 'a2xadm_••••••••••••' . esc_html( $fim ) : 'Nenhuma chave: API de admin desligada' ) . '</code>' . ( $fim ? '<span class="a2x-tag ok">Ativa</span>' : '<span class="a2x-tag mu">Desligada</span>' ) . '</div>';
		if ( $fim ) {
			echo '<p class="a2x-hint">Gerada em ' . esc_html( self::data( $criada ) ) . '.</p>';
		}
		echo '<div class="a2x-acts">';
		self::form_ini( 'admin_chave', 'inl' );
		echo '<button class="a2x-btn pri"' . ( $fim ? ' data-confirmar="Gerar uma nova chave de admin? A atual deixa de funcionar na hora."' : '' ) . '>' . ( $fim ? 'Gerar nova chave' : 'Gerar chave de admin' ) . '</button></form>';
		if ( $fim ) {
			self::form_ini( 'admin_revogar', 'inl' );
			echo '<button class="a2x-btn dan" data-confirmar="Revogar a chave de admin? A API de administração fica desligada.">Revogar</button></form>';
		}
		echo '</div></div>';

		echo '<div class="a2x-card"><h2>Proteção e logs</h2>';
		self::form_ini( 'config' );
		echo '<div class="a2x-field"><label for="a2x-lim">Falhas seguidas que bloqueiam um usuário por 15 minutos</label><input id="a2x-lim" type="number" min="0" max="1000" name="limite" value="' . esc_attr( (int) get_option( 'aut2x_limite_tentativas', 10 ) ) . '"><span class="a2x-hint">Conta por usuário e aplicação, não por IP, porque as chamadas chegam do servidor da aplicação. Use 0 para desligar.</span></div>';
		echo '<div class="a2x-field"><label for="a2x-ret">Guardar logs por (dias)</label><input id="a2x-ret" type="number" min="0" max="3650" name="retencao" value="' . esc_attr( (int) get_option( 'aut2x_retencao_dias', 180 ) ) . '"><span class="a2x-hint">Registros mais antigos são apagados uma vez por dia. Use 0 para guardar tudo.</span></div>';
		echo '<div class="a2x-field"><label for="a2x-ip">Cabeçalho com o IP real (opcional)</label><input id="a2x-ip" name="cabecalho_ip" value="' . esc_attr( get_option( 'aut2x_cabecalho_ip', '' ) ) . '" placeholder="ex.: CF-Connecting-IP"><span class="a2x-hint">Só preencha se o site estiver atrás de um proxy ou CDN, como o Cloudflare. Em branco, usa o IP da conexão.</span></div>';
		echo '<label class="a2x-chk"><input type="checkbox" name="apagar" value="1"' . checked( (int) get_option( 'aut2x_apagar_ao_excluir', 0 ), 1, false ) . '> Apagar aplicações, usuários e logs quando o plugin for excluído</label>';
		echo '<div class="a2x-acts"><button class="a2x-btn pri">Salvar</button></div></form></div></div>';

		echo '<div class="a2x-card" style="margin-top:16px"><h2>Endereços</h2><table class="a2x-t a2x-codes"><tbody><tr><td>Login</td><td><code>POST ' . esc_html( $base ) . 'login</code></td></tr><tr><td>Administração</td><td><code>' . esc_html( $base ) . 'admin/aplicacoes</code>, <code>…/admin/usuarios</code>, <code>…/admin/logs</code>, <code>…/admin/resumo</code></td></tr></tbody></table><p class="a2x-hint">Se o site usa o LiteSpeed Cache, ele já é avisado para não guardar as respostas do Aut2x. Ainda assim, vale excluir <code>/wp-json/aut2x/</code> do cache nas configurações do plugin de cache.</p></div>';
	}

	/* --------------------------------------------------------------- ações */

	private static function resultado( $r, $pagina, $ok_msg, $args = array() ) {
		if ( is_wp_error( $r ) ) {
			self::aviso( 'erro', $r->get_error_message() );
		} else {
			self::aviso( 'ok', $ok_msg );
		}
		self::voltar( $pagina, $args );
	}

	public static function acao_app_criar() {
		self::exigir( 'app_criar' );
		$r = Aut2x_Core::criar_app(
			array(
				'nome'      => self::post( 'nome' ),
				'slug'      => self::post( 'slug' ),
				'descricao' => self::post( 'descricao' ),
				'cor'       => self::post( 'cor' ),
			)
		);
		if ( is_wp_error( $r ) ) {
			self::aviso( 'erro', $r->get_error_message() );
		} else {
			self::aviso( 'ok', 'Aplicação ' . $r[0]->nome . ' criada. Copie a chave de API agora:', array( 'chave' => $r[1] ) );
		}
		self::voltar( 'aut2x-aplicacoes' );
	}

	public static function acao_app_editar() {
		self::exigir( 'app_editar' );
		$r = Aut2x_Core::atualizar_app(
			(int) self::post( 'id' ),
			array(
				'nome'      => self::post( 'nome' ),
				'descricao' => self::post( 'descricao' ),
				'cor'       => self::post( 'cor' ),
				'ativa'     => self::post( 'ativa', '0' ),
			)
		);
		self::resultado( $r, 'aut2x-aplicacoes', 'Aplicação atualizada.' );
	}

	public static function acao_app_chave() {
		self::exigir( 'app_chave' );
		$r = Aut2x_Core::nova_chave_app( (int) self::post( 'id' ) );
		if ( is_wp_error( $r ) ) {
			self::aviso( 'erro', $r->get_error_message() );
		} else {
			self::aviso( 'ok', 'Nova chave de ' . $r[0]->nome . ' gerada. A anterior deixou de funcionar. Copie a nova agora:', array( 'chave' => $r[1] ) );
		}
		self::voltar( 'aut2x-aplicacoes' );
	}

	public static function acao_app_revogar() {
		self::exigir( 'app_revogar' );
		$r = Aut2x_Core::revogar_chave_app( (int) self::post( 'id' ) );
		self::resultado( $r, 'aut2x-aplicacoes', 'Chave revogada. As chamadas dessa aplicação passam a receber 403.' );
	}

	public static function acao_app_ativa() {
		self::exigir( 'app_ativa' );
		$r = Aut2x_Core::atualizar_app( (int) self::post( 'id' ), array( 'ativa' => self::post( 'ativa' ) ) );
		self::resultado( $r, 'aut2x-aplicacoes', 'Aplicação atualizada.' );
	}

	public static function acao_usuario_criar() {
		self::exigir( 'usuario_criar' );
		$r = Aut2x_Core::criar_usuario( (int) self::post( 'app_id' ), (string) self::post( 'usuario' ), (string) self::post( 'senha' ), '1' === self::post( 'ativo', '0' ) );
		$app = Aut2x_Core::obter_app( (int) self::post( 'app_id' ) );
		self::resultado( $r, 'aut2x-usuarios', is_wp_error( $r ) ? '' : 'Usuário ' . $r->usuario . ' criado em ' . ( $app ? $app->nome : '' ) . '.', $app ? array( 'app' => $app->slug ) : array() );
	}

	public static function acao_usuario_editar() {
		self::exigir( 'usuario_editar' );
		$dados = array();
		if ( '' !== self::post( 'senha' ) ) {
			$dados['senha'] = (string) self::post( 'senha' );
		}
		if ( '' !== self::post( 'ativo' ) ) {
			$dados['ativo'] = self::post( 'ativo' );
		}
		$r   = Aut2x_Core::atualizar_usuario( (int) self::post( 'id' ), $dados );
		$msg = isset( $dados['senha'] ) ? 'Senha alterada.' : ( isset( $dados['ativo'] ) && '1' === $dados['ativo'] ? 'Usuário ativado.' : 'Usuário desativado.' );
		$app = is_wp_error( $r ) ? null : Aut2x_Core::obter_app( (int) $r->app_id );
		self::resultado( $r, 'aut2x-usuarios', ( is_wp_error( $r ) ? '' : $r->usuario . ': ' ) . $msg, $app ? array( 'app' => $app->slug ) : array() );
	}

	public static function acao_usuario_excluir() {
		self::exigir( 'usuario_excluir' );
		$u = Aut2x_Core::obter_usuario( (int) self::post( 'id' ) );
		$r = Aut2x_Core::excluir_usuario( (int) self::post( 'id' ) );
		self::resultado( $r, 'aut2x-usuarios', $u ? 'Usuário ' . $u->usuario . ' excluído.' : 'Usuário excluído.' );
	}

	public static function acao_testar() {
		self::exigir( 'testar' );
		$app = Aut2x_Core::obter_app( (int) self::post( 'app_id' ) );
		$usr = (string) self::post( 'usuario' );
		$r   = Aut2x_Core::autenticar( $app, $usr, (string) self::post( 'senha' ), 'teste' );
		$corpo = $r['ok']
			? array( 'ok' => true, 'usuario' => $r['usuario']->usuario, 'aplicacao' => $app->slug, 'em' => gmdate( 'Y-m-d\TH:i:s\Z' ) )
			: array( 'ok' => false, 'erro' => $r['erro'] );
		set_transient(
			'aut2x_teste_' . get_current_user_id(),
			array( 'app_id' => $app ? (int) $app->id : 0, 'usuario' => $usr, 'status' => $r['status'], 'motivo' => $r['motivo'], 'corpo' => $corpo ),
			300
		);
		self::voltar( 'aut2x-testar' );
	}

	public static function acao_csv() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Acesso negado.', 403 );
		}
		check_admin_referer( 'aut2x_csv' );
		$x = self::filtros_logs_get();
		list( $linhas ) = Aut2x_Core::consultar_logs( $x['f'], 5000, 0 );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="aut2x-logs-' . ( $x['app'] ? $x['app']->slug . '-' : '' ) . gmdate( 'Ymd-His' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // BOM para o Excel abrir acentos corretamente
		fputcsv( $out, array( 'data_hora', 'aplicacao', 'usuario', 'resultado', 'motivo', 'ip', 'origem' ), ';' );
		foreach ( $linhas as $l ) {
			$usuario = (string) $l->usuario;
			if ( preg_match( '/^[=+\-@]/', $usuario ) ) {
				$usuario = "'" . $usuario; // evita fórmulas no Excel
			}
			fputcsv( $out, array( self::data( $l->criado_em, 'Y-m-d H:i:s' ), $l->app_slug, $usuario, $l->sucesso ? 'sucesso' : 'falha', $l->motivo, $l->ip, $l->origem ), ';' );
		}
		fclose( $out );
		exit;
	}

	public static function acao_config() {
		self::exigir( 'config' );
		update_option( 'aut2x_limite_tentativas', max( 0, min( 1000, (int) self::post( 'limite', 10 ) ) ) );
		update_option( 'aut2x_retencao_dias', max( 0, min( 3650, (int) self::post( 'retencao', 180 ) ) ) );
		$cab = preg_replace( '/[^A-Za-z0-9-]/', '', (string) self::post( 'cabecalho_ip' ) );
		update_option( 'aut2x_cabecalho_ip', $cab );
		update_option( 'aut2x_apagar_ao_excluir', '1' === self::post( 'apagar' ) ? 1 : 0 );
		self::aviso( 'ok', 'Configurações salvas.' );
		self::voltar( 'aut2x-config' );
	}

	public static function acao_admin_chave() {
		self::exigir( 'admin_chave' );
		$chave = Aut2x_Core::nova_chave_admin();
		self::aviso( 'ok', 'Chave de admin gerada. Copie agora e guarde como uma senha:', array( 'chave' => $chave ) );
		self::voltar( 'aut2x-config' );
	}

	public static function acao_admin_revogar() {
		self::exigir( 'admin_revogar' );
		Aut2x_Core::revogar_chave_admin();
		self::aviso( 'ok', 'Chave de admin revogada. A API de administração está desligada.' );
		self::voltar( 'aut2x-config' );
	}
}
