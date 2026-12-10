<?php
/**
 * API REST do Aut2x.
 *
 *  POST /wp-json/aut2x/v1/login              (cabeçalho X-Aut2x-Key)
 *  /wp-json/aut2x/v1/admin/...               (cabeçalho X-Aut2x-Admin-Key)
 */

defined( 'ABSPATH' ) || exit;

class Aut2x_API {

	const NS = 'aut2x/v1';

	public static function registrar_rotas() {
		register_rest_route(
			self::NS,
			'/login',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'login' ),
				'permission_callback' => '__return_true', // a chave da aplicação é conferida no callback
			)
		);

		$admin = array( __CLASS__, 'permissao_admin' );

		register_rest_route(
			self::NS,
			'/admin/aplicacoes',
			array(
				array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'apps_listar' ), 'permission_callback' => $admin ),
				array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'apps_criar' ), 'permission_callback' => $admin ),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/aplicacoes/(?P<app>[a-z0-9-]+)',
			array(
				array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'apps_obter' ), 'permission_callback' => $admin ),
				array( 'methods' => 'POST, PUT, PATCH', 'callback' => array( __CLASS__, 'apps_atualizar' ), 'permission_callback' => $admin ),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/aplicacoes/(?P<app>[a-z0-9-]+)/chave',
			array(
				array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'apps_nova_chave' ), 'permission_callback' => $admin ),
				array( 'methods' => 'DELETE', 'callback' => array( __CLASS__, 'apps_revogar_chave' ), 'permission_callback' => $admin ),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/usuarios',
			array(
				array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'usuarios_listar' ), 'permission_callback' => $admin ),
				array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'usuarios_criar' ), 'permission_callback' => $admin ),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/usuarios/(?P<id>\d+)',
			array(
				array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'usuarios_obter' ), 'permission_callback' => $admin ),
				array( 'methods' => 'POST, PUT, PATCH', 'callback' => array( __CLASS__, 'usuarios_atualizar' ), 'permission_callback' => $admin ),
				array( 'methods' => 'DELETE', 'callback' => array( __CLASS__, 'usuarios_excluir' ), 'permission_callback' => $admin ),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/logs',
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'logs_listar' ), 'permission_callback' => $admin )
		);
		register_rest_route(
			self::NS,
			'/admin/resumo',
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'resumo' ), 'permission_callback' => $admin )
		);

		add_filter( 'rest_post_dispatch', array( __CLASS__, 'sem_cache' ), 10, 3 );
	}

	/** Nenhuma resposta do Aut2x pode ser guardada em cache (LiteSpeed da Hostinger, proxies etc.). */
	public static function sem_cache( $resposta, $server, $request ) {
		if ( 0 === strpos( $request->get_route(), '/' . self::NS ) && $resposta instanceof WP_HTTP_Response ) {
			$resposta->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );
			$resposta->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
			do_action( 'litespeed_control_set_nocache', 'aut2x' );
		}
		return $resposta;
	}

	private static function json( $dados, $status = 200 ) {
		return new WP_REST_Response( $dados, $status );
	}

	/* --------------------------------------------------------------- login */

	public static function login( WP_REST_Request $req ) {
		$chave = (string) $req->get_header( 'x_aut2x_key' );
		$ip    = Aut2x_Core::ip_cliente();
		$app   = Aut2x_Core::app_por_chave( $chave );

		if ( ! $app ) {
			if ( Aut2x_Core::ip_bloqueado( $ip, 'api', Aut2x_Core::LIMITE_CHAVE_IP ) ) {
				return self::json( array( 'ok' => false, 'erro' => 'muitas_tentativas' ), 429 );
			}
			$u = $req->get_param( 'usuario' );
			Aut2x_Core::registrar_log( null, is_scalar( $u ) && '' !== $u ? Aut2x_Core::normalizar_usuario( $u ) : '(vazio)', false, 'Chave de API inválida', $ip, 'api' );
			return self::json( array( 'ok' => false, 'erro' => 'chave_invalida' ), 403 );
		}

		$usuario = $req->get_param( 'usuario' );
		$senha   = $req->get_param( 'senha' );
		$r       = Aut2x_Core::autenticar(
			$app,
			is_scalar( $usuario ) ? (string) $usuario : '',
			is_scalar( $senha ) ? (string) $senha : '',
			'api'
		);

		if ( ! $r['ok'] ) {
			return self::json( array( 'ok' => false, 'erro' => $r['erro'] ), $r['status'] );
		}
		return self::json(
			array(
				'ok'        => true,
				'usuario'   => $r['usuario']->usuario,
				'aplicacao' => $app->slug,
				'em'        => gmdate( 'Y-m-d\TH:i:s\Z' ),
			)
		);
	}

	/* --------------------------------------------------------------- admin */

	public static function permissao_admin( WP_REST_Request $req ) {
		// O WordPress pode chamar esta verificação mais de uma vez por requisição (cabeçalho Allow).
		static $cache = array();
		$chave = (string) $req->get_header( 'x_aut2x_admin_key' );
		$id    = spl_object_hash( $req ) . '|' . $chave;
		if ( isset( $cache[ $id ] ) ) {
			return $cache[ $id ];
		}
		if ( Aut2x_Core::chave_admin_valida( $chave ) ) {
			return $cache[ $id ] = true;
		}
		$ip = Aut2x_Core::ip_cliente();
		if ( Aut2x_Core::ip_bloqueado( $ip, 'admin', Aut2x_Core::LIMITE_ADMIN_IP ) ) {
			return $cache[ $id ] = new WP_Error( 'muitas_tentativas', 'Muitas tentativas com chave de admin inválida. Aguarde 15 minutos.', array( 'status' => 429 ) );
		}
		Aut2x_Core::registrar_log( null, '(admin)', false, 'Chave de admin inválida', $ip, 'admin' );
		return $cache[ $id ] = new WP_Error( 'chave_admin_invalida', 'Chave de admin ausente ou inválida.', array( 'status' => 403 ) );
	}

	public static function apps_listar() {
		$apps = array_map( array( 'Aut2x_Core', 'formatar_app' ), Aut2x_Core::listar_apps() );
		return self::json( array( 'aplicacoes' => $apps ) );
	}

	public static function apps_obter( WP_REST_Request $req ) {
		$app = Aut2x_Core::obter_app( $req['app'] );
		if ( ! $app ) {
			return Aut2x_Core::erro( 'app_nao_encontrada', 'Aplicação não encontrada.', 404 );
		}
		return self::json( array( 'aplicacao' => Aut2x_Core::formatar_app( $app ) ) );
	}

	public static function apps_criar( WP_REST_Request $req ) {
		$r = Aut2x_Core::criar_app( $req->get_params() );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return self::json(
			array(
				'aplicacao' => Aut2x_Core::formatar_app( $r[0] ),
				'chave'     => $r[1],
				'aviso'     => 'Guarde a chave agora: ela não será exibida novamente.',
			),
			201
		);
	}

	public static function apps_atualizar( WP_REST_Request $req ) {
		$app = Aut2x_Core::obter_app( $req['app'] );
		if ( ! $app ) {
			return Aut2x_Core::erro( 'app_nao_encontrada', 'Aplicação não encontrada.', 404 );
		}
		$dados = array_intersect_key( $req->get_params(), array_flip( array( 'nome', 'descricao', 'cor', 'ativa' ) ) );
		$r     = Aut2x_Core::atualizar_app( (int) $app->id, $dados );
		return is_wp_error( $r ) ? $r : self::json( array( 'aplicacao' => Aut2x_Core::formatar_app( $r ) ) );
	}

	public static function apps_nova_chave( WP_REST_Request $req ) {
		$app = Aut2x_Core::obter_app( $req['app'] );
		if ( ! $app ) {
			return Aut2x_Core::erro( 'app_nao_encontrada', 'Aplicação não encontrada.', 404 );
		}
		$r = Aut2x_Core::nova_chave_app( (int) $app->id );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return self::json(
			array(
				'aplicacao' => Aut2x_Core::formatar_app( $r[0] ),
				'chave'     => $r[1],
				'aviso'     => 'A chave anterior deixou de funcionar. Guarde esta agora: ela não será exibida novamente.',
			)
		);
	}

	public static function apps_revogar_chave( WP_REST_Request $req ) {
		$app = Aut2x_Core::obter_app( $req['app'] );
		if ( ! $app ) {
			return Aut2x_Core::erro( 'app_nao_encontrada', 'Aplicação não encontrada.', 404 );
		}
		$r = Aut2x_Core::revogar_chave_app( (int) $app->id );
		return is_wp_error( $r ) ? $r : self::json( array( 'aplicacao' => Aut2x_Core::formatar_app( $r ) ) );
	}

	private static function app_do_filtro( WP_REST_Request $req ) {
		$ref = $req->get_param( 'aplicacao' );
		if ( null === $ref || '' === $ref ) {
			return 0;
		}
		$app = Aut2x_Core::obter_app( $ref );
		return $app ? (int) $app->id : -1;
	}

	public static function usuarios_listar( WP_REST_Request $req ) {
		$app_id = self::app_do_filtro( $req );
		if ( -1 === $app_id ) {
			return Aut2x_Core::erro( 'app_nao_encontrada', 'Aplicação não encontrada.', 404 );
		}
		$limite = $req->get_param( 'por_pagina' ) ? (int) $req->get_param( 'por_pagina' ) : 100;
		$pagina = max( 1, (int) $req->get_param( 'pagina' ) );
		list( $linhas, $total ) = Aut2x_Core::listar_usuarios(
			array(
				'app_id' => $app_id,
				'ativo'  => $req->get_param( 'ativo' ),
				'busca'  => $req->get_param( 'busca' ),
				'limite' => $limite,
				'offset' => ( $pagina - 1 ) * $limite,
			)
		);
		$saida = array();
		foreach ( $linhas as $l ) {
			$f              = Aut2x_Core::formatar_usuario( $l, (object) array( 'slug' => $l->app_slug ) );
			$saida[]        = $f;
		}
		return self::json( array( 'usuarios' => $saida, 'total' => $total, 'pagina' => $pagina ) );
	}

	public static function usuarios_obter( WP_REST_Request $req ) {
		$u = Aut2x_Core::obter_usuario( (int) $req['id'] );
		if ( ! $u ) {
			return Aut2x_Core::erro( 'usuario_nao_encontrado', 'Usuário não encontrado.', 404 );
		}
		return self::json( array( 'usuario' => Aut2x_Core::formatar_usuario( $u ) ) );
	}

	public static function usuarios_criar( WP_REST_Request $req ) {
		$ativo = $req->get_param( 'ativo' );
		$r     = Aut2x_Core::criar_usuario(
			(string) $req->get_param( 'aplicacao' ),
			(string) $req->get_param( 'usuario' ),
			(string) $req->get_param( 'senha' ),
			null === $ativo ? true : rest_sanitize_boolean( $ativo )
		);
		return is_wp_error( $r ) ? $r : self::json( array( 'usuario' => Aut2x_Core::formatar_usuario( $r ) ), 201 );
	}

	public static function usuarios_atualizar( WP_REST_Request $req ) {
		$dados = array_intersect_key( $req->get_params(), array_flip( array( 'usuario', 'senha', 'ativo' ) ) );
		$r     = Aut2x_Core::atualizar_usuario( (int) $req['id'], $dados );
		return is_wp_error( $r ) ? $r : self::json( array( 'usuario' => Aut2x_Core::formatar_usuario( $r ) ) );
	}

	public static function usuarios_excluir( WP_REST_Request $req ) {
		$r = Aut2x_Core::excluir_usuario( (int) $req['id'] );
		return is_wp_error( $r ) ? $r : self::json( array( 'excluido' => true ) );
	}

	public static function logs_listar( WP_REST_Request $req ) {
		$app_id = self::app_do_filtro( $req );
		if ( -1 === $app_id ) {
			return Aut2x_Core::erro( 'app_nao_encontrada', 'Aplicação não encontrada.', 404 );
		}
		$limite = $req->get_param( 'por_pagina' ) ? max( 1, min( 500, (int) $req->get_param( 'por_pagina' ) ) ) : 50;
		$pagina = max( 1, (int) $req->get_param( 'pagina' ) );
		$f      = array(
			'app_id'    => $app_id,
			'resultado' => $req->get_param( 'resultado' ),
			'dias'      => $req->get_param( 'dias' ) ? (int) $req->get_param( 'dias' ) : 7,
			'busca'     => $req->get_param( 'busca' ),
		);
		list( $linhas, $total ) = Aut2x_Core::consultar_logs( $f, $limite, ( $pagina - 1 ) * $limite );
		return self::json(
			array(
				'logs'   => array_map( array( 'Aut2x_Core', 'formatar_log' ), $linhas ),
				'total'  => $total,
				'pagina' => $pagina,
				'totais' => Aut2x_Core::totais_logs( $f ),
			)
		);
	}

	public static function resumo( WP_REST_Request $req ) {
		$dias = $req->get_param( 'dias' ) ? max( 1, min( 365, (int) $req->get_param( 'dias' ) ) ) : 7;
		$apps = array();
		foreach ( Aut2x_Core::resumo_por_app( $dias ) as $a ) {
			$apps[] = array(
				'aplicacao'       => $a->slug,
				'nome'            => $a->nome,
				'ativa'           => (bool) $a->ativa,
				'usuarios'        => (int) $a->usuarios,
				'usuarios_ativos' => (int) $a->usuarios_ativos,
				'sucesso'         => (int) $a->ok,
				'falha'           => (int) $a->falha,
			);
		}
		return self::json(
			array(
				'dias'       => $dias,
				'totais'     => Aut2x_Core::totais_logs( array( 'dias' => $dias ) ),
				'aplicacoes' => $apps,
			)
		);
	}
}
