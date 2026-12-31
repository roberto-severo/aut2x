<?php
/**
 * Roteador e endpoints da API do Aut2x.
 *
 *   POST /v1/login                         cabeçalho X-Aut2x-Key (aplicações)
 *   /v1/cadastro/{app}, /v1/confirmacao    página de cadastro (público, só se a aplicação liberar)
 *   /v1/admin/...                          cabeçalho X-Aut2x-Admin-Key, ou sessão do painel + X-CSRF-Token
 *   /v1/painel/...                         login do painel
 */
class Aut2x_Api {

	private static $corpo;
	private static $via_sessao = false;
	private static $admin;

	/* ------------------------------------------------------------- roteador */

	private static function rotas() {
		return array(
			// método, padrão, função, acesso (publico | admin | sessao)
			array( 'GET', '#^/v1/status$#', 'status', 'publico' ),
			array( 'POST', '#^/v1/login$#', 'login', 'publico' ),

			array( 'GET', '#^/v1/cadastro/([a-z0-9-]+)$#', 'cadastro_abrir', 'publico' ),
			array( 'POST', '#^/v1/cadastro/([a-z0-9-]+)$#', 'cadastro_pedir', 'publico' ),
			array( 'POST', '#^/v1/confirmacao/ver$#', 'confirmacao_ver', 'publico' ),
			array( 'POST', '#^/v1/confirmacao$#', 'confirmacao_confirmar', 'publico' ),

			array( 'GET', '#^/v1/painel/estado$#', 'painel_estado', 'publico' ),
			array( 'POST', '#^/v1/painel/instalar$#', 'painel_instalar', 'publico' ),
			array( 'POST', '#^/v1/painel/entrar$#', 'painel_entrar', 'publico' ),
			array( 'POST', '#^/v1/painel/sair$#', 'painel_sair', 'sessao' ),
			array( 'POST', '#^/v1/painel/senha$#', 'painel_senha', 'sessao' ),

			array( 'GET', '#^/v1/admin/aplicacoes$#', 'apps_listar', 'admin' ),
			array( 'POST', '#^/v1/admin/aplicacoes$#', 'apps_criar', 'admin' ),
			array( 'GET', '#^/v1/admin/aplicacoes/([a-z0-9-]+)$#', 'apps_obter', 'admin' ),
			array( 'PATCH|PUT|POST', '#^/v1/admin/aplicacoes/([a-z0-9-]+)$#', 'apps_atualizar', 'admin' ),
			array( 'POST', '#^/v1/admin/aplicacoes/([a-z0-9-]+)/chave$#', 'apps_nova_chave', 'admin' ),
			array( 'DELETE', '#^/v1/admin/aplicacoes/([a-z0-9-]+)/chave$#', 'apps_revogar_chave', 'admin' ),

			array( 'GET', '#^/v1/admin/aplicacoes/([a-z0-9-]+)/permissoes$#', 'permissoes_obter', 'admin' ),
			array( 'PUT|POST', '#^/v1/admin/aplicacoes/([a-z0-9-]+)/permissoes$#', 'permissoes_salvar', 'admin' ),

			array( 'PUT|POST', '#^/v1/admin/aplicacoes/([a-z0-9-]+)/cadastro$#', 'cadastro_configurar', 'admin' ),
			array( 'GET', '#^/v1/admin/cadastros$#', 'cadastros_listar', 'admin' ),
			array( 'POST', '#^/v1/admin/cadastros/(\d+)/aprovar$#', 'cadastros_aprovar', 'admin' ),
			array( 'DELETE', '#^/v1/admin/cadastros/(\d+)$#', 'cadastros_recusar', 'admin' ),
			array( 'POST', '#^/v1/admin/email-teste$#', 'email_testar', 'sessao' ),

			array( 'GET', '#^/v1/admin/usuarios$#', 'usuarios_listar', 'admin' ),
			array( 'POST', '#^/v1/admin/usuarios$#', 'usuarios_criar', 'admin' ),
			array( 'GET', '#^/v1/admin/usuarios/(\d+)$#', 'usuarios_obter', 'admin' ),
			array( 'PATCH|PUT|POST', '#^/v1/admin/usuarios/(\d+)$#', 'usuarios_atualizar', 'admin' ),
			array( 'DELETE', '#^/v1/admin/usuarios/(\d+)$#', 'usuarios_excluir', 'admin' ),

			array( 'GET', '#^/v1/admin/logs$#', 'logs_listar', 'admin' ),
			array( 'GET', '#^/v1/admin/logs\.csv$#', 'logs_csv', 'admin' ),
			array( 'GET', '#^/v1/admin/resumo$#', 'resumo', 'admin' ),
			array( 'POST', '#^/v1/admin/testar$#', 'testar', 'admin' ),

			array( 'GET', '#^/v1/admin/chave-admin$#', 'chave_admin_info', 'sessao' ),
			array( 'POST', '#^/v1/admin/chave-admin$#', 'chave_admin_nova', 'sessao' ),
			array( 'DELETE', '#^/v1/admin/chave-admin$#', 'chave_admin_revogar', 'sessao' ),
			array( 'GET', '#^/v1/admin/config$#', 'config_obter', 'sessao' ),
			array( 'POST|PATCH|PUT', '#^/v1/admin/config$#', 'config_salvar', 'sessao' ),
		);
	}

	public static function executar( $caminho ) {
		header( 'Cache-Control: no-store, no-cache, must-revalidate, private' );
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: no-referrer' );

		$metodo  = strtoupper( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : 'GET' );
		$caminho = '/' . trim( (string) $caminho, '/' );

		try {
			try {
				self::despachar( $metodo, $caminho );
			} catch ( PDOException $e ) {
				// 1146 = tabela não existe: banco recém-criado. Cria as tabelas e tenta de novo uma vez.
				if ( ! isset( $e->errorInfo[1] ) || 1146 !== (int) $e->errorInfo[1] ) {
					throw $e;
				}
				Aut2x_Db::instalar_schema();
				self::despachar( $metodo, $caminho );
			}
		} catch ( Aut2x_Erro $e ) {
			self::json( array( 'ok' => false, 'erro' => $e->codigo, 'mensagem' => $e->getMessage() ), $e->status );
		} catch ( Throwable $e ) {
			error_log( 'Aut2x: ' . $e->getMessage() . ' em ' . $e->getFile() . ':' . $e->getLine() );
			$corpo = array( 'ok' => false, 'erro' => 'erro_interno', 'mensagem' => 'Erro interno no Aut2x.' );
			if ( aut2x_config( 'depurar', false ) ) {
				$corpo['detalhe'] = $e->getMessage();
			}
			self::json( $corpo, 500 );
		}
	}

	private static function despachar( $metodo, $caminho ) {
		{
			$achou_caminho = false;
			foreach ( self::rotas() as $r ) {
				if ( ! preg_match( $r[1], $caminho, $m ) ) {
					continue;
				}
				$achou_caminho = true;
				if ( ! in_array( $metodo, explode( '|', $r[0] ), true ) ) {
					continue;
				}
				Aut2x_Db::migrar();
				self::autorizar( $r[3], $metodo );
				$args = array_slice( $m, 1 );
				$res  = call_user_func_array( array( __CLASS__, $r[2] ), $args );
				Aut2x_Core::limpeza_diaria();
				if ( null !== $res ) {
					self::json( $res[1], $res[0] );
				}
				return;
			}
			if ( $achou_caminho ) {
				throw new Aut2x_Erro( 'metodo_nao_permitido', 'Método não permitido para este endereço.', 405 );
			}
			throw new Aut2x_Erro( 'nao_encontrado', 'Endereço não encontrado.', 404 );
		}
	}

	private static function autorizar( $acesso, $metodo ) {
		if ( 'publico' === $acesso ) {
			return;
		}
		$admin = Aut2x_Sessao::admin();
		if ( $admin ) {
			if ( 'GET' !== $metodo && ! Aut2x_Sessao::csrf_valido( self::cabecalho( 'X-CSRF-Token' ) ) ) {
				throw new Aut2x_Erro( 'csrf_invalido', 'Sessão expirada. Recarregue a página.', 403 );
			}
			self::$via_sessao = true;
			self::$admin      = $admin;
			return;
		}
		if ( 'sessao' === $acesso ) {
			throw new Aut2x_Erro( 'nao_autenticado', 'Entre no painel para continuar.', 401 );
		}
		$chave = self::cabecalho( 'X-Aut2x-Admin-Key' );
		if ( Aut2x_Core::chave_admin_valida( $chave ) ) {
			return;
		}
		$ip = Aut2x_Core::ip_cliente();
		if ( Aut2x_Core::ip_bloqueado( $ip, 'Chave de admin inválida', Aut2x_Core::LIMITE_ADMIN_IP ) ) {
			throw new Aut2x_Erro( 'muitas_tentativas', 'Muitas tentativas com chave de admin inválida. Aguarde 15 minutos.', 429 );
		}
		Aut2x_Core::log( null, '(admin)', false, 'Chave de admin inválida', $ip, 'admin' );
		throw new Aut2x_Erro( 'chave_admin_invalida', 'Chave de admin ausente ou inválida.', 403 );
	}

	/* ------------------------------------------------------------ utilidades */

	private static function json( $dados, $status = 200 ) {
		http_response_code( $status );
		header( 'Content-Type: application/json; charset=utf-8' );
		echo json_encode( $dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	private static function cabecalho( $nome ) {
		$k = 'HTTP_' . strtoupper( str_replace( '-', '_', $nome ) );
		return isset( $_SERVER[ $k ] ) ? (string) $_SERVER[ $k ] : '';
	}

	/** Corpo JSON ou de formulário. */
	private static function corpo() {
		if ( null === self::$corpo ) {
			$tipo = isset( $_SERVER['CONTENT_TYPE'] ) ? strtolower( $_SERVER['CONTENT_TYPE'] ) : '';
			$raw  = (string) file_get_contents( 'php://input', false, null, 0, 262144 );
			if ( false !== strpos( $tipo, 'json' ) || ( '' !== $raw && '{' === $raw[0] ) ) {
				$d = json_decode( $raw, true );
				if ( null === $d && '' !== trim( $raw ) ) {
					throw new Aut2x_Erro( 'json_invalido', 'O corpo da requisição não é um JSON válido.' );
				}
				self::$corpo = is_array( $d ) ? $d : array();
			} elseif ( ! empty( $_POST ) ) {
				self::$corpo = $_POST;
			} else {
				parse_str( $raw, $d );
				self::$corpo = is_array( $d ) ? $d : array();
			}
		}
		return self::$corpo;
	}

	private static function param( $k, $padrao = null ) {
		$c = self::corpo();
		if ( array_key_exists( $k, $c ) ) {
			return $c[ $k ];
		}
		return isset( $_GET[ $k ] ) ? $_GET[ $k ] : $padrao;
	}

	private static function q( $k, $padrao = null ) {
		return isset( $_GET[ $k ] ) && is_scalar( $_GET[ $k ] ) ? (string) $_GET[ $k ] : $padrao;
	}

	private static function app_do_filtro() {
		$ref = self::q( 'aplicacao', '' );
		if ( '' === $ref ) {
			return 0;
		}
		return (int) Aut2x_Core::exigir_app( $ref )->id;
	}

	private static function so( $d, $campos ) {
		return array_intersect_key( $d, array_flip( $campos ) );
	}

	/* --------------------------------------------------------------- público */

	public static function status() {
		// Consulta o banco: confirma a conexão e, num banco vazio, dispara a criação das tabelas.
		$schema = Aut2x_Db::valor( "SELECT valor FROM a2x_opcoes WHERE nome = 'versao_schema'" );
		return array( 200, array( 'ok' => true, 'servico' => 'Aut2x', 'versao' => AUT2X_VERSAO, 'banco' => 'ok', 'schema' => $schema ) );
	}

	public static function login() {
		$ip  = Aut2x_Core::ip_cliente();
		$app = Aut2x_Core::app_por_chave( self::cabecalho( 'X-Aut2x-Key' ) );
		if ( ! $app ) {
			if ( Aut2x_Core::ip_bloqueado( $ip, 'Chave de API inválida', Aut2x_Core::LIMITE_CHAVE_IP ) ) {
				return array( 429, array( 'ok' => false, 'erro' => 'muitas_tentativas' ) );
			}
			$u = Aut2x_Core::normalizar_usuario( self::param( 'usuario', '' ) );
			Aut2x_Core::log( null, '' === $u ? '(vazio)' : $u, false, 'Chave de API inválida', $ip, 'api' );
			return array( 403, array( 'ok' => false, 'erro' => 'chave_invalida' ) );
		}
		$r = Aut2x_Core::autenticar( $app, self::param( 'usuario', '' ), self::param( 'senha', '' ), 'api' );
		if ( ! $r['ok'] ) {
			return array( $r['status'], array( 'ok' => false, 'erro' => $r['erro'] ) );
		}
		return array( 200, self::corpo_aprovado( $app, $r['usuario'] ) );
	}

	private static function corpo_aprovado( $app, $usuario ) {
		$corpo = array( 'ok' => true, 'usuario' => $usuario->usuario, 'aplicacao' => $app->slug );
		// Só para aplicações que usam autorização. As demais recebem a mesma resposta de sempre.
		if ( Aut2x_Permissoes::catalogo( $app->id ) ) {
			$corpo['permissoes'] = Aut2x_Permissoes::de_usuario( $usuario->id );
		}
		// Opção do cadastro da aplicação, desligada por padrão. null = usuário sem e-mail.
		if ( $app->login_email ) {
			$corpo['email'] = $usuario->email;
		}
		$corpo['em'] = gmdate( 'Y-m-d\TH:i:s\Z' );
		return $corpo;
	}

	/* ---------------------------------------------------------------- painel */

	public static function painel_estado() {
		$admin = Aut2x_Sessao::admin();
		return array(
			200,
			array(
				'instalado' => Aut2x_Sessao::instalado(),
				'admin'     => Aut2x_Sessao::formatar( $admin ),
				'csrf'      => Aut2x_Sessao::csrf(),
				'versao'    => AUT2X_VERSAO,
			),
		);
	}

	public static function painel_instalar() {
		$a = Aut2x_Sessao::instalar( self::param( 'codigo', '' ), self::param( 'usuario', '' ), self::param( 'senha', '' ) );
		return array( 201, array( 'ok' => true, 'admin' => Aut2x_Sessao::formatar( $a ), 'csrf' => Aut2x_Sessao::csrf() ) );
	}

	public static function painel_entrar() {
		$a = Aut2x_Sessao::entrar( self::param( 'usuario', '' ), self::param( 'senha', '' ) );
		return array( 200, array( 'ok' => true, 'admin' => Aut2x_Sessao::formatar( $a ), 'csrf' => Aut2x_Sessao::csrf() ) );
	}

	public static function painel_sair() {
		Aut2x_Sessao::sair();
		return array( 200, array( 'ok' => true, 'csrf' => Aut2x_Sessao::csrf() ) );
	}

	public static function painel_senha() {
		Aut2x_Sessao::trocar_senha( self::$admin, self::param( 'atual', '' ), self::param( 'nova', '' ) );
		return array( 200, array( 'ok' => true ) );
	}

	/* ------------------------------------------------------------ aplicações */

	public static function apps_listar() {
		$apps = array();
		foreach ( Aut2x_Core::resumo_por_app( 7 ) as $a ) {
			$f                    = Aut2x_Core::formatar_app( $a );
			$f['usuarios']        = (int) $a->usuarios;
			$f['usuarios_ativos'] = (int) $a->usuarios_ativos;
			$f['sucesso_7d']      = (int) $a->ok;
			$f['falha_7d']        = (int) $a->falha;
			$apps[]               = $f;
		}
		return array( 200, array( 'aplicacoes' => $apps ) );
	}

	public static function apps_obter( $ref ) {
		return array( 200, array( 'aplicacao' => Aut2x_Core::formatar_app( Aut2x_Core::exigir_app( $ref ) ) ) );
	}

	public static function apps_criar() {
		list( $a, $chave ) = Aut2x_Core::criar_app( self::so( self::corpo(), array( 'nome', 'slug', 'descricao', 'cor', 'login_email' ) ) );
		return array( 201, array( 'aplicacao' => Aut2x_Core::formatar_app( $a ), 'chave' => $chave, 'aviso' => 'Guarde a chave agora: ela não será exibida novamente.' ) );
	}

	public static function apps_atualizar( $ref ) {
		$a = Aut2x_Core::atualizar_app( $ref, self::so( self::corpo(), array( 'nome', 'descricao', 'cor', 'ativa', 'login_email' ) ) );
		return array( 200, array( 'aplicacao' => Aut2x_Core::formatar_app( $a ) ) );
	}

	public static function apps_nova_chave( $ref ) {
		list( $a, $chave ) = Aut2x_Core::nova_chave_app( $ref );
		return array( 200, array( 'aplicacao' => Aut2x_Core::formatar_app( $a ), 'chave' => $chave, 'aviso' => 'A chave anterior deixou de funcionar. Guarde esta agora: ela não será exibida novamente.' ) );
	}

	public static function apps_revogar_chave( $ref ) {
		return array( 200, array( 'aplicacao' => Aut2x_Core::formatar_app( Aut2x_Core::revogar_chave_app( $ref ) ) ) );
	}

	public static function permissoes_obter( $ref ) {
		return array( 200, array( 'permissoes' => Aut2x_Permissoes::catalogo( Aut2x_Core::exigir_app( $ref )->id ), 'modelo' => Aut2x_Permissoes::modelo() ) );
	}

	public static function permissoes_salvar( $ref ) {
		return array( 200, array( 'permissoes' => Aut2x_Permissoes::salvar_catalogo( Aut2x_Core::exigir_app( $ref )->id, self::corpo() ) ) );
	}

	/* -------------------------------------- cadastro pelo próprio usuário */

	public static function cadastro_abrir( $ref ) {
		return array( 200, Aut2x_Cadastro::abrir( $ref ) );
	}

	public static function cadastro_pedir( $ref ) {
		return array( 201, Aut2x_Cadastro::pedir( $ref, self::corpo() ) );
	}

	public static function confirmacao_ver() {
		return array( 200, Aut2x_Cadastro::ver( self::param( 'token', '' ) ) );
	}

	public static function confirmacao_confirmar() {
		return array( 200, Aut2x_Cadastro::confirmar( self::param( 'token', '' ) ) );
	}

	public static function cadastro_configurar( $ref ) {
		$a = Aut2x_Cadastro::configurar( Aut2x_Core::exigir_app( $ref ), self::so( self::corpo(), array( 'aberto', 'aprovacao', 'confirma_email', 'iniciais' ) ) );
		return array( 200, array( 'aplicacao' => Aut2x_Core::formatar_app( $a ) ) );
	}

	public static function cadastros_listar() {
		return array( 200, array( 'cadastros' => Aut2x_Cadastro::pendentes( self::app_do_filtro() ) ) );
	}

	public static function cadastros_aprovar( $id ) {
		list( $u, $avisado ) = Aut2x_Cadastro::aprovar( $id, self::so( self::corpo(), array( 'permissoes' ) ) );
		return array( 201, array( 'usuario' => Aut2x_Core::formatar_usuario( $u ), 'avisado' => $avisado ) );
	}

	public static function cadastros_recusar( $id ) {
		return array( 200, array( 'recusado' => true, 'usuario' => Aut2x_Cadastro::recusar( $id )->usuario ) );
	}

	public static function email_testar() {
		$para = Aut2x_Core::email( self::param( 'para', '' ) );
		if ( null === $para ) {
			throw new Aut2x_Erro( 'email_invalido', 'Informe o e-mail que vai receber o teste.' );
		}
		Aut2x_Cadastro::testar_email( $para );
		return array( 200, array( 'ok' => true ) );
	}

	/* -------------------------------------------------------------- usuários */

	public static function usuarios_listar() {
		$por = max( 1, min( 500, (int) self::q( 'por_pagina', 100 ) ) );
		$pag = max( 1, (int) self::q( 'pagina', 1 ) );
		list( $rows, $total ) = Aut2x_Core::listar_usuarios(
			array(
				'app_id' => self::app_do_filtro(),
				'ativo'  => self::q( 'ativo', '' ),
				'busca'  => self::q( 'busca', '' ),
				'limite' => $por,
				'offset' => ( $pag - 1 ) * $por,
			)
		);
		$saida = array();
		$perms = Aut2x_Permissoes::de_usuarios( array_column( $rows, 'id' ) );
		foreach ( $rows as $u ) {
			$f             = Aut2x_Core::formatar_usuario( $u, $u->app_slug, $perms[ (int) $u->id ] );
			$f['app_nome'] = $u->app_nome;
			$f['app_cor']  = $u->app_cor;
			$saida[]       = $f;
		}
		return array( 200, array( 'usuarios' => $saida, 'total' => $total, 'pagina' => $pag, 'por_pagina' => $por ) );
	}

	public static function usuarios_obter( $id ) {
		return array( 200, array( 'usuario' => Aut2x_Core::formatar_usuario( Aut2x_Core::exigir_usuario( $id ) ) ) );
	}

	public static function usuarios_criar() {
		$ativo = self::param( 'ativo', null );
		$u     = Aut2x_Core::criar_usuario(
			(string) self::param( 'aplicacao', '' ),
			self::param( 'usuario', '' ),
			self::param( 'senha', '' ),
			null === $ativo ? true : Aut2x_Core::booleano( $ativo ),
			self::so( self::corpo(), array( 'permissoes' ) ),
			self::so( self::corpo(), array( 'email', 'celular' ) )
		);
		return array( 201, array( 'usuario' => Aut2x_Core::formatar_usuario( $u ) ) );
	}

	public static function usuarios_atualizar( $id ) {
		$u = Aut2x_Core::atualizar_usuario( $id, self::so( self::corpo(), array( 'usuario', 'senha', 'ativo', 'permissoes', 'email', 'celular' ) ) );
		return array( 200, array( 'usuario' => Aut2x_Core::formatar_usuario( $u ) ) );
	}

	public static function usuarios_excluir( $id ) {
		$u = Aut2x_Core::excluir_usuario( $id );
		return array( 200, array( 'excluido' => true, 'usuario' => $u->usuario, 'aplicacao' => $u->app_slug ) );
	}

	/* ------------------------------------------------------------------ logs */

	private static function filtros_logs() {
		$dias = (int) self::q( 'dias', 7 );
		return array(
			'app_id'    => self::app_do_filtro(),
			'resultado' => self::q( 'resultado', '' ),
			'dias'      => $dias > 0 ? min( 3650, $dias ) : 7,
			'busca'     => self::q( 'busca', '' ),
		);
	}

	public static function logs_listar() {
		$f   = self::filtros_logs();
		$por = max( 1, min( 500, (int) self::q( 'por_pagina', 50 ) ) );
		$pag = max( 1, (int) self::q( 'pagina', 1 ) );
		list( $rows, $total ) = Aut2x_Core::consultar_logs( $f, $por, ( $pag - 1 ) * $por );
		return array(
			200,
			array(
				'logs'       => array_map( array( 'Aut2x_Core', 'formatar_log' ), $rows ),
				'total'      => $total,
				'pagina'     => $pag,
				'por_pagina' => $por,
				'totais'     => Aut2x_Core::totais_logs( $f ),
			),
		);
	}

	public static function logs_csv() {
		$f = self::filtros_logs();
		list( $rows ) = Aut2x_Core::consultar_logs( $f, 10000, 0 );
		$tz = new DateTimeZone( (string) aut2x_config( 'fuso', 'America/Sao_Paulo' ) );
		http_response_code( 200 );
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="aut2x-logs-' . gmdate( 'Ymd-His' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, array( 'data_hora', 'aplicacao', 'usuario', 'resultado', 'motivo', 'ip', 'origem' ), ';' );
		foreach ( $rows as $l ) {
			$d = new DateTime( $l->criado_em, new DateTimeZone( 'UTC' ) );
			$d->setTimezone( $tz );
			$u = (string) $l->usuario;
			if ( preg_match( '/^[=+\-@]/', $u ) ) {
				$u = "'" . $u; // evita fórmulas no Excel
			}
			fputcsv( $out, array( $d->format( 'Y-m-d H:i:s' ), $l->app_slug, $u, $l->sucesso ? 'sucesso' : 'falha', $l->motivo, $l->ip, $l->origem ), ';' );
		}
		fclose( $out );
		return null;
	}

	public static function resumo() {
		$dias = max( 1, min( 365, (int) self::q( 'dias', 7 ) ) );
		$apps = array();
		foreach ( Aut2x_Core::resumo_por_app( $dias ) as $a ) {
			$apps[] = array(
				'aplicacao'       => $a->slug,
				'nome'            => $a->nome,
				'cor'             => $a->cor,
				'ativa'           => (bool) $a->ativa,
				'usuarios'        => (int) $a->usuarios,
				'usuarios_ativos' => (int) $a->usuarios_ativos,
				'sucesso'         => (int) $a->ok,
				'falha'           => (int) $a->falha,
			);
		}
		list( $falhas ) = Aut2x_Core::consultar_logs( array( 'resultado' => '0', 'dias' => 7 ), 8 );
		return array(
			200,
			array(
				'dias'            => $dias,
				'totais'          => Aut2x_Core::totais_logs( array( 'dias' => $dias ) ),
				'totais_24h'      => Aut2x_Core::totais_logs( array( 'dias' => 1 ) ),
				'aplicacoes'      => $apps,
				'serie_14_dias'   => Aut2x_Core::serie_diaria( 14 ),
				'falhas_recentes' => array_map( array( 'Aut2x_Core', 'formatar_log' ), $falhas ),
			),
		);
	}

	public static function testar() {
		$app = Aut2x_Core::exigir_app( (string) self::param( 'aplicacao', '' ) );
		$r   = Aut2x_Core::autenticar( $app, self::param( 'usuario', '' ), self::param( 'senha', '' ), 'teste' );
		$corpo = $r['ok']
			? self::corpo_aprovado( $app, $r['usuario'] )
			: array( 'ok' => false, 'erro' => $r['erro'] );
		return array( 200, array( 'status' => $r['status'], 'resposta' => $corpo, 'motivo_no_log' => $r['motivo'] ) );
	}

	/* ------------------------------------------------- só pela sessão do painel */

	public static function chave_admin_info() {
		return array( 200, Aut2x_Core::info_chave_admin() );
	}

	public static function chave_admin_nova() {
		$chave = Aut2x_Core::nova_chave_admin();
		return array( 200, array_merge( Aut2x_Core::info_chave_admin(), array( 'chave' => $chave ) ) );
	}

	public static function chave_admin_revogar() {
		Aut2x_Core::revogar_chave_admin();
		return array( 200, Aut2x_Core::info_chave_admin() );
	}

	public static function config_obter() {
		return array(
			200,
			array(
				'limite_tentativas' => (int) Aut2x_Db::opcao( 'limite_tentativas', 10 ),
				'retencao_dias'     => (int) Aut2x_Db::opcao( 'retencao_dias', 180 ),
				'cabecalho_ip'      => (string) Aut2x_Db::opcao( 'cabecalho_ip', '' ),
				'contato_privacidade' => (string) Aut2x_Db::opcao( 'contato_privacidade', '' ),
				'fuso'              => (string) aut2x_config( 'fuso', 'America/Sao_Paulo' ),
				'versao'            => AUT2X_VERSAO,
				'email'             => Aut2x_Email::situacao(),
			),
		);
	}

	public static function config_salvar() {
		$c = self::corpo();
		if ( isset( $c['limite_tentativas'] ) ) {
			Aut2x_Db::salvar_opcao( 'limite_tentativas', max( 0, min( 1000, (int) $c['limite_tentativas'] ) ) );
		}
		if ( isset( $c['retencao_dias'] ) ) {
			Aut2x_Db::salvar_opcao( 'retencao_dias', max( 0, min( 3650, (int) $c['retencao_dias'] ) ) );
		}
		if ( isset( $c['cabecalho_ip'] ) ) {
			Aut2x_Db::salvar_opcao( 'cabecalho_ip', preg_replace( '/[^A-Za-z0-9-]/', '', (string) $c['cabecalho_ip'] ) );
		}
		if ( isset( $c['contato_privacidade'] ) ) {
			Aut2x_Db::salvar_opcao( 'contato_privacidade', Aut2x_Core::texto( $c['contato_privacidade'], 190 ) );
		}
		return self::config_obter();
	}
}
