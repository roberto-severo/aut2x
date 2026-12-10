<?php
/**
 * Regras de negócio do Aut2x: aplicações, chaves, usuários, autenticação e logs.
 * Usado tanto pela API REST quanto pelo painel no wp-admin.
 */

defined( 'ABSPATH' ) || exit;

class Aut2x_Core {

	const JANELA_BLOQUEIO_MIN = 15;
	const LIMITE_CHAVE_IP     = 30;
	const LIMITE_ADMIN_IP     = 10;
	const CORES               = array( '#0f766e', '#7c3aed', '#c2410c', '#2563eb', '#be185d', '#4d7c0f', '#475569' );

	/* ------------------------------------------------------------------ util */

	public static function agora() {
		return current_time( 'mysql', true ); // UTC
	}

	public static function ip_cliente() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$cab = (string) get_option( 'aut2x_cabecalho_ip', '' );
		if ( '' !== $cab ) {
			$chave = 'HTTP_' . strtoupper( str_replace( '-', '_', $cab ) );
			if ( ! empty( $_SERVER[ $chave ] ) ) {
				$lista = explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $chave ] ) ) );
				$cand  = trim( $lista[0] );
				if ( filter_var( $cand, FILTER_VALIDATE_IP ) ) {
					$ip = $cand;
				}
			}
		}
		return substr( $ip, 0, 45 );
	}

	/** Data UTC do banco em ISO 8601. */
	public static function iso( $mysql ) {
		return $mysql ? str_replace( ' ', 'T', $mysql ) . 'Z' : null;
	}

	/** Hash bcrypt fictício para igualar o tempo de resposta quando o usuário não existe. */
	private static function hash_ficticio() {
		$h = get_option( 'aut2x_hash_ficticio' );
		if ( ! $h ) {
			$h = password_hash( wp_generate_password( 32, true, true ), PASSWORD_DEFAULT );
			update_option( 'aut2x_hash_ficticio', $h, false );
		}
		return $h;
	}

	public static function normalizar_usuario( $usuario ) {
		$usuario = trim( (string) $usuario );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $usuario, 'UTF-8' ) : strtolower( $usuario );
	}

	public static function erro( $codigo, $mensagem, $status = 400 ) {
		return new WP_Error( $codigo, $mensagem, array( 'status' => $status ) );
	}

	/* ---------------------------------------------------------------- chaves */

	public static function gerar_chave_app() {
		return 'a2x_' . bin2hex( random_bytes( 20 ) );
	}

	public static function gerar_chave_admin() {
		return 'a2xadm_' . bin2hex( random_bytes( 20 ) );
	}

	public static function hash_chave( $chave ) {
		return hash( 'sha256', (string) $chave );
	}

	/** Gera e grava uma nova chave de admin; devolve a chave em texto (exibida uma vez). */
	public static function nova_chave_admin() {
		$chave = self::gerar_chave_admin();
		update_option( 'aut2x_admin_chave_hash', self::hash_chave( $chave ), false );
		update_option( 'aut2x_admin_chave_fim', substr( $chave, -4 ), false );
		update_option( 'aut2x_admin_chave_criada_em', self::agora(), false );
		return $chave;
	}

	public static function revogar_chave_admin() {
		delete_option( 'aut2x_admin_chave_hash' );
		delete_option( 'aut2x_admin_chave_fim' );
		delete_option( 'aut2x_admin_chave_criada_em' );
	}

	public static function chave_admin_valida( $chave ) {
		$hash = (string) get_option( 'aut2x_admin_chave_hash', '' );
		if ( '' === $hash || ! is_string( $chave ) || ! preg_match( '/^a2xadm_[0-9a-f]{40}$/', $chave ) ) {
			return false;
		}
		return hash_equals( $hash, self::hash_chave( $chave ) );
	}

	/* ----------------------------------------------------------- aplicações */

	public static function formatar_app( $row ) {
		if ( ! $row ) {
			return null;
		}
		return array(
			'id'              => (int) $row->id,
			'slug'            => $row->slug,
			'nome'            => $row->nome,
			'descricao'       => $row->descricao,
			'cor'             => $row->cor,
			'ativa'           => (bool) $row->ativa,
			'tem_chave'       => ! empty( $row->chave_hash ),
			'chave_fim'       => $row->chave_hash ? $row->chave_fim : '',
			'chave_criada_em' => $row->chave_criada_em ? self::iso( $row->chave_criada_em ) : null,
			'criada_em'       => self::iso( $row->criada_em ),
		);
	}

	public static function listar_apps() {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . Aut2x_DB::apps() . ' ORDER BY ativa DESC, nome ASC' );
	}

	/** Aceita id numérico ou slug. */
	public static function obter_app( $ref ) {
		global $wpdb;
		$t = Aut2x_DB::apps();
		if ( is_numeric( $ref ) ) {
			return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", (int) $ref ) );
		}
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE slug = %s", sanitize_title( (string) $ref ) ) );
	}

	public static function app_por_chave( $chave ) {
		global $wpdb;
		if ( ! is_string( $chave ) || ! preg_match( '/^a2x_[0-9a-f]{40}$/', $chave ) ) {
			return null;
		}
		$hash = self::hash_chave( $chave );
		$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Aut2x_DB::apps() . ' WHERE chave_hash = %s', $hash ) );
		return ( $row && hash_equals( $row->chave_hash, $hash ) ) ? $row : null;
	}

	/** @return array{0:object,1:string}|WP_Error  [app, chave em texto] */
	public static function criar_app( $dados ) {
		global $wpdb;
		$nome = trim( sanitize_text_field( isset( $dados['nome'] ) ? $dados['nome'] : '' ) );
		if ( '' === $nome || mb_strlen( $nome ) > 100 ) {
			return self::erro( 'nome_invalido', 'Informe o nome da aplicação (até 100 caracteres).' );
		}
		$slug = sanitize_title( ! empty( $dados['slug'] ) ? $dados['slug'] : $nome );
		$slug = substr( $slug, 0, 60 );
		if ( '' === $slug || is_numeric( $slug ) ) {
			return self::erro( 'slug_invalido', 'Identificador inválido: use letras, números e hífens.' );
		}
		if ( self::obter_app( $slug ) ) {
			return self::erro( 'app_existente', 'Já existe uma aplicação com o identificador "' . $slug . '".', 409 );
		}
		$cor = self::cor_valida( isset( $dados['cor'] ) ? $dados['cor'] : '' );
		if ( ! $cor ) {
			$total = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Aut2x_DB::apps() );
			$cor   = self::CORES[ $total % count( self::CORES ) ];
		}
		$chave = self::gerar_chave_app();
		$ok    = $wpdb->insert(
			Aut2x_DB::apps(),
			array(
				'slug'            => $slug,
				'nome'            => $nome,
				'descricao'       => substr( sanitize_text_field( isset( $dados['descricao'] ) ? $dados['descricao'] : '' ), 0, 255 ),
				'cor'             => $cor,
				'chave_hash'      => self::hash_chave( $chave ),
				'chave_fim'       => substr( $chave, -4 ),
				'chave_criada_em' => self::agora(),
				'ativa'           => 1,
				'criada_em'       => self::agora(),
			)
		);
		if ( ! $ok ) {
			return self::erro( 'erro_banco', 'Não foi possível gravar a aplicação.', 500 );
		}
		return array( self::obter_app( (int) $wpdb->insert_id ), $chave );
	}

	public static function atualizar_app( $id, $dados ) {
		global $wpdb;
		$app = self::obter_app( $id );
		if ( ! $app ) {
			return self::erro( 'app_nao_encontrada', 'Aplicação não encontrada.', 404 );
		}
		$campos = array();
		if ( isset( $dados['nome'] ) ) {
			$nome = trim( sanitize_text_field( $dados['nome'] ) );
			if ( '' === $nome || mb_strlen( $nome ) > 100 ) {
				return self::erro( 'nome_invalido', 'Informe o nome da aplicação (até 100 caracteres).' );
			}
			$campos['nome'] = $nome;
		}
		if ( isset( $dados['descricao'] ) ) {
			$campos['descricao'] = substr( sanitize_text_field( $dados['descricao'] ), 0, 255 );
		}
		if ( isset( $dados['cor'] ) ) {
			$cor = self::cor_valida( $dados['cor'] );
			if ( ! $cor ) {
				return self::erro( 'cor_invalida', 'Cor inválida: use o formato #RRGGBB.' );
			}
			$campos['cor'] = $cor;
		}
		if ( isset( $dados['ativa'] ) ) {
			$campos['ativa'] = rest_sanitize_boolean( $dados['ativa'] ) ? 1 : 0;
		}
		if ( $campos ) {
			$wpdb->update( Aut2x_DB::apps(), $campos, array( 'id' => $app->id ) );
		}
		return self::obter_app( (int) $app->id );
	}

	/** @return array{0:object,1:string}|WP_Error */
	public static function nova_chave_app( $id ) {
		global $wpdb;
		$app = self::obter_app( $id );
		if ( ! $app ) {
			return self::erro( 'app_nao_encontrada', 'Aplicação não encontrada.', 404 );
		}
		$chave = self::gerar_chave_app();
		$wpdb->update(
			Aut2x_DB::apps(),
			array(
				'chave_hash'      => self::hash_chave( $chave ),
				'chave_fim'       => substr( $chave, -4 ),
				'chave_criada_em' => self::agora(),
			),
			array( 'id' => $app->id )
		);
		return array( self::obter_app( (int) $app->id ), $chave );
	}

	public static function revogar_chave_app( $id ) {
		global $wpdb;
		$app = self::obter_app( $id );
		if ( ! $app ) {
			return self::erro( 'app_nao_encontrada', 'Aplicação não encontrada.', 404 );
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . Aut2x_DB::apps() . " SET chave_hash = NULL, chave_fim = '' WHERE id = %d", $app->id ) );
		return self::obter_app( (int) $app->id );
	}

	private static function cor_valida( $cor ) {
		$cor = sanitize_hex_color( (string) $cor );
		return ( $cor && 7 === strlen( $cor ) ) ? strtolower( $cor ) : null;
	}

	/* ------------------------------------------------------------- usuários */

	public static function formatar_usuario( $row, $app = null ) {
		if ( ! $row ) {
			return null;
		}
		if ( ! $app ) {
			$app = self::obter_app( (int) $row->app_id );
		}
		return array(
			'id'            => (int) $row->id,
			'usuario'       => $row->usuario,
			'aplicacao'     => $app ? $app->slug : null,
			'ativo'         => (bool) $row->ativo,
			'criado_em'     => self::iso( $row->criado_em ),
			'atualizado_em' => self::iso( $row->atualizado_em ),
			'ultimo_acesso' => $row->ultimo_acesso ? self::iso( $row->ultimo_acesso ) : null,
		);
	}

	public static function obter_usuario( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Aut2x_DB::usuarios() . ' WHERE id = %d', (int) $id ) );
	}

	/**
	 * @param array $f app_id, busca, ativo ('1'|'0'|''), limite, offset
	 * @return array{0:array,1:int} [linhas, total]
	 */
	public static function listar_usuarios( $f = array() ) {
		global $wpdb;
		$where = array( '1=1' );
		$args  = array();
		if ( ! empty( $f['app_id'] ) ) {
			$where[] = 'u.app_id = %d';
			$args[]  = (int) $f['app_id'];
		}
		if ( isset( $f['ativo'] ) && '' !== $f['ativo'] && null !== $f['ativo'] ) {
			$where[] = 'u.ativo = %d';
			$args[]  = rest_sanitize_boolean( $f['ativo'] ) ? 1 : 0;
		}
		if ( ! empty( $f['busca'] ) ) {
			$where[] = 'u.usuario LIKE %s';
			$args[]  = '%' . $wpdb->esc_like( self::normalizar_usuario( $f['busca'] ) ) . '%';
		}
		$limite = isset( $f['limite'] ) ? max( 1, min( 500, (int) $f['limite'] ) ) : 100;
		$offset = isset( $f['offset'] ) ? max( 0, (int) $f['offset'] ) : 0;
		$w      = implode( ' AND ', $where );
		$tu     = Aut2x_DB::usuarios();
		$ta     = Aut2x_DB::apps();
		$sqlT   = "SELECT COUNT(*) FROM $tu u WHERE $w";
		$sqlL   = "SELECT u.*, a.slug AS app_slug, a.nome AS app_nome, a.cor AS app_cor FROM $tu u LEFT JOIN $ta a ON a.id = u.app_id WHERE $w ORDER BY a.nome ASC, u.usuario ASC LIMIT %d OFFSET %d";
		$total  = (int) ( $args ? $wpdb->get_var( $wpdb->prepare( $sqlT, $args ) ) : $wpdb->get_var( $sqlT ) );
		$linhas = $wpdb->get_results( $wpdb->prepare( $sqlL, array_merge( $args, array( $limite, $offset ) ) ) );
		return array( $linhas, $total );
	}

	public static function validar_nome_usuario( $usuario ) {
		if ( ! preg_match( '/^[a-z0-9][a-z0-9._@-]{1,59}$/', $usuario ) ) {
			return self::erro( 'usuario_invalido', 'Nome de usuário inválido: de 2 a 60 caracteres, só letras sem acento, números e . _ @ -' );
		}
		return true;
	}

	public static function validar_senha( $senha ) {
		$senha = (string) $senha;
		if ( strlen( $senha ) < 8 || strlen( $senha ) > 200 ) {
			return self::erro( 'senha_invalida', 'A senha precisa ter de 8 a 200 caracteres.' );
		}
		return true;
	}

	public static function criar_usuario( $app_ref, $usuario, $senha, $ativo = true ) {
		global $wpdb;
		$app = self::obter_app( $app_ref );
		if ( ! $app ) {
			return self::erro( 'app_nao_encontrada', 'Aplicação não encontrada.', 404 );
		}
		$usuario = self::normalizar_usuario( $usuario );
		$v       = self::validar_nome_usuario( $usuario );
		if ( is_wp_error( $v ) ) {
			return $v;
		}
		$v = self::validar_senha( $senha );
		if ( is_wp_error( $v ) ) {
			return $v;
		}
		$existe = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Aut2x_DB::usuarios() . ' WHERE app_id = %d AND usuario = %s', $app->id, $usuario ) );
		if ( $existe ) {
			return self::erro( 'usuario_existente', 'O usuário "' . $usuario . '" já existe em ' . $app->nome . '.', 409 );
		}
		$agora = self::agora();
		$ok    = $wpdb->insert(
			Aut2x_DB::usuarios(),
			array(
				'app_id'        => $app->id,
				'usuario'       => $usuario,
				'senha_hash'    => password_hash( (string) $senha, PASSWORD_DEFAULT ),
				'ativo'         => $ativo ? 1 : 0,
				'criado_em'     => $agora,
				'atualizado_em' => $agora,
			)
		);
		if ( ! $ok ) {
			return self::erro( 'erro_banco', 'Não foi possível gravar o usuário.', 500 );
		}
		return self::obter_usuario( (int) $wpdb->insert_id );
	}

	public static function atualizar_usuario( $id, $dados ) {
		global $wpdb;
		$u = self::obter_usuario( $id );
		if ( ! $u ) {
			return self::erro( 'usuario_nao_encontrado', 'Usuário não encontrado.', 404 );
		}
		$campos = array();
		if ( isset( $dados['senha'] ) && '' !== $dados['senha'] ) {
			$v = self::validar_senha( $dados['senha'] );
			if ( is_wp_error( $v ) ) {
				return $v;
			}
			$campos['senha_hash'] = password_hash( (string) $dados['senha'], PASSWORD_DEFAULT );
		}
		if ( isset( $dados['ativo'] ) ) {
			$campos['ativo'] = rest_sanitize_boolean( $dados['ativo'] ) ? 1 : 0;
		}
		if ( isset( $dados['usuario'] ) ) {
			$novo = self::normalizar_usuario( $dados['usuario'] );
			if ( $novo !== $u->usuario ) {
				$v = self::validar_nome_usuario( $novo );
				if ( is_wp_error( $v ) ) {
					return $v;
				}
				$existe = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Aut2x_DB::usuarios() . ' WHERE app_id = %d AND usuario = %s AND id <> %d', $u->app_id, $novo, $u->id ) );
				if ( $existe ) {
					return self::erro( 'usuario_existente', 'Já existe um usuário "' . $novo . '" nesta aplicação.', 409 );
				}
				$campos['usuario'] = $novo;
			}
		}
		if ( $campos ) {
			$campos['atualizado_em'] = self::agora();
			$wpdb->update( Aut2x_DB::usuarios(), $campos, array( 'id' => $u->id ) );
		}
		return self::obter_usuario( (int) $u->id );
	}

	public static function excluir_usuario( $id ) {
		global $wpdb;
		$u = self::obter_usuario( $id );
		if ( ! $u ) {
			return self::erro( 'usuario_nao_encontrado', 'Usuário não encontrado.', 404 );
		}
		$wpdb->delete( Aut2x_DB::usuarios(), array( 'id' => $u->id ) );
		return true;
	}

	/* -------------------------------------------------------- autenticação */

	/**
	 * Confere usuário e senha numa aplicação já identificada pela chave.
	 * @return array{ok:bool,erro?:string,status:int,motivo:string,usuario?:object}
	 */
	public static function autenticar( $app, $usuario, $senha, $origem = 'api' ) {
		global $wpdb;
		$ip      = self::ip_cliente();
		$usuario = self::normalizar_usuario( $usuario );
		$senha   = (string) $senha;
		$nomeLog = '' === $usuario ? '(vazio)' : substr( $usuario, 0, 60 );

		if ( ! $app || ! $app->ativa || empty( $app->chave_hash ) ) {
			$motivo = ! $app ? 'Chave de API inválida' : ( ! $app->ativa ? 'Aplicação desativada' : 'Chave de API revogada' );
			self::registrar_log( $app ? $app->id : null, $nomeLog, false, $motivo, $ip, $origem );
			return array( 'ok' => false, 'erro' => 'chave_invalida', 'status' => 403, 'motivo' => $motivo );
		}

		if ( '' === $usuario || '' === $senha ) {
			self::registrar_log( $app->id, $nomeLog, false, 'Usuário ou senha em branco', $ip, $origem );
			return array( 'ok' => false, 'erro' => 'credenciais_invalidas', 'status' => 401, 'motivo' => 'Usuário ou senha em branco' );
		}

		if ( self::usuario_bloqueado( $app->id, $nomeLog ) ) {
			self::registrar_log( $app->id, $nomeLog, false, 'Bloqueado: excesso de tentativas', $ip, $origem );
			return array( 'ok' => false, 'erro' => 'muitas_tentativas', 'status' => 429, 'motivo' => 'Bloqueado: excesso de tentativas' );
		}

		$u = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Aut2x_DB::usuarios() . ' WHERE app_id = %d AND usuario = %s', $app->id, $usuario ) );

		if ( ! $u ) {
			// Gasta o mesmo tempo de um password_verify para não revelar se o usuário existe.
			password_verify( $senha, self::hash_ficticio() );
			$motivo = 'Usuário inexistente';
		} elseif ( ! password_verify( $senha, $u->senha_hash ) ) {
			$motivo = 'Senha incorreta';
		} elseif ( ! $u->ativo ) {
			$motivo = 'Usuário inativo';
		} else {
			$motivo = '';
		}

		if ( '' !== $motivo ) {
			self::registrar_log( $app->id, $nomeLog, false, $motivo, $ip, $origem );
			return array( 'ok' => false, 'erro' => 'credenciais_invalidas', 'status' => 401, 'motivo' => $motivo );
		}

		$campos = array( 'ultimo_acesso' => self::agora() );
		if ( password_needs_rehash( $u->senha_hash, PASSWORD_DEFAULT ) ) {
			$campos['senha_hash'] = password_hash( $senha, PASSWORD_DEFAULT );
		}
		$wpdb->update( Aut2x_DB::usuarios(), $campos, array( 'id' => $u->id ) );
		self::registrar_log( $app->id, $u->usuario, true, '', $ip, $origem );
		return array( 'ok' => true, 'status' => 200, 'motivo' => '', 'usuario' => $u );
	}

	/** Falhas seguidas do mesmo usuário na mesma aplicação, na janela de bloqueio. */
	public static function usuario_bloqueado( $app_id, $usuario ) {
		global $wpdb;
		$limite = (int) get_option( 'aut2x_limite_tentativas', 10 );
		if ( $limite <= 0 ) {
			return false;
		}
		$desde = gmdate( 'Y-m-d H:i:s', time() - self::JANELA_BLOQUEIO_MIN * MINUTE_IN_SECONDS );
		$t     = Aut2x_DB::logs();
		// Conta só as falhas depois do último sucesso (por id, para não depender da precisão de segundos).
		$ultimo_ok = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(id) FROM $t WHERE app_id = %d AND usuario = %s AND sucesso = 1 AND criado_em >= %s", $app_id, $usuario, $desde ) );
		$falhas    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE app_id = %d AND usuario = %s AND sucesso = 0 AND criado_em >= %s AND id > %d AND motivo IN ('Senha incorreta','Usuário inexistente','Usuário inativo')", $app_id, $usuario, $desde, $ultimo_ok ) );
		return $falhas >= $limite;
	}

	/** Bloqueio por IP para chaves erradas (de app ou de admin). */
	public static function ip_bloqueado( $ip, $origem, $limite ) {
		global $wpdb;
		$desde = gmdate( 'Y-m-d H:i:s', time() - self::JANELA_BLOQUEIO_MIN * MINUTE_IN_SECONDS );
		$motivos = 'admin' === $origem ? "('Chave de admin inválida')" : "('Chave de API inválida')";
		$n = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Aut2x_DB::logs() . " WHERE ip = %s AND sucesso = 0 AND criado_em >= %s AND motivo IN $motivos", $ip, $desde ) );
		return $n >= $limite;
	}

	/* ----------------------------------------------------------------- logs */

	public static function registrar_log( $app_id, $usuario, $sucesso, $motivo, $ip, $origem = 'api' ) {
		global $wpdb;
		$wpdb->insert(
			Aut2x_DB::logs(),
			array(
				'criado_em' => self::agora(),
				'app_id'    => $app_id ? (int) $app_id : null,
				'usuario'   => substr( (string) $usuario, 0, 60 ),
				'sucesso'   => $sucesso ? 1 : 0,
				'motivo'    => substr( (string) $motivo, 0, 80 ),
				'ip'        => substr( (string) $ip, 0, 45 ),
				'origem'    => substr( (string) $origem, 0, 10 ),
			)
		);
	}

	/**
	 * @param array $f app_id, resultado ('1'|'0'|''), dias, busca, origem
	 * @return array{0:string,1:array} [where, args]
	 */
	private static function filtros_logs( $f ) {
		global $wpdb;
		$where = array( '1=1' );
		$args  = array();
		if ( ! empty( $f['app_id'] ) ) {
			$where[] = 'l.app_id = %d';
			$args[]  = (int) $f['app_id'];
		}
		if ( isset( $f['resultado'] ) && '' !== $f['resultado'] && null !== $f['resultado'] ) {
			$where[] = 'l.sucesso = %d';
			$args[]  = rest_sanitize_boolean( $f['resultado'] ) ? 1 : 0;
		}
		if ( ! empty( $f['dias'] ) ) {
			$where[] = 'l.criado_em >= %s';
			$args[]  = gmdate( 'Y-m-d H:i:s', time() - (int) $f['dias'] * DAY_IN_SECONDS );
		}
		if ( ! empty( $f['busca'] ) ) {
			$like    = '%' . $wpdb->esc_like( trim( (string) $f['busca'] ) ) . '%';
			$where[] = '(l.usuario LIKE %s OR l.ip LIKE %s)';
			$args[]  = $like;
			$args[]  = $like;
		}
		if ( ! empty( $f['origem'] ) ) {
			$where[] = 'l.origem = %s';
			$args[]  = (string) $f['origem'];
		}
		return array( implode( ' AND ', $where ), $args );
	}

	/** @return array{0:array,1:int} [linhas, total] */
	public static function consultar_logs( $f = array(), $limite = 50, $offset = 0 ) {
		global $wpdb;
		list( $w, $args ) = self::filtros_logs( $f );
		$tl     = Aut2x_DB::logs();
		$ta     = Aut2x_DB::apps();
		$sqlT   = "SELECT COUNT(*) FROM $tl l WHERE $w";
		$total  = (int) ( $args ? $wpdb->get_var( $wpdb->prepare( $sqlT, $args ) ) : $wpdb->get_var( $sqlT ) );
		$sqlL   = "SELECT l.*, a.slug AS app_slug, a.nome AS app_nome, a.cor AS app_cor FROM $tl l LEFT JOIN $ta a ON a.id = l.app_id WHERE $w ORDER BY l.criado_em DESC, l.id DESC LIMIT %d OFFSET %d";
		$linhas = $wpdb->get_results( $wpdb->prepare( $sqlL, array_merge( $args, array( max( 1, min( 5000, (int) $limite ) ), max( 0, (int) $offset ) ) ) ) );
		return array( $linhas, $total );
	}

	/** Totais de sucesso e falha com os mesmos filtros. */
	public static function totais_logs( $f = array() ) {
		global $wpdb;
		list( $w, $args ) = self::filtros_logs( $f );
		$sql = 'SELECT SUM(l.sucesso = 1) AS ok, SUM(l.sucesso = 0) AS falha, COUNT(DISTINCT CASE WHEN l.sucesso = 1 THEN l.usuario END) AS usuarios FROM ' . Aut2x_DB::logs() . " l WHERE $w";
		$r   = $args ? $wpdb->get_row( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_row( $sql );
		return array(
			'sucesso'  => (int) ( $r ? $r->ok : 0 ),
			'falha'    => (int) ( $r ? $r->falha : 0 ),
			'usuarios' => (int) ( $r ? $r->usuarios : 0 ),
		);
	}

	public static function formatar_log( $l ) {
		return array(
			'id'        => (int) $l->id,
			'em'        => self::iso( $l->criado_em ),
			'aplicacao' => isset( $l->app_slug ) ? $l->app_slug : null,
			'usuario'   => $l->usuario,
			'sucesso'   => (bool) $l->sucesso,
			'motivo'    => $l->motivo,
			'ip'        => $l->ip,
			'origem'    => $l->origem,
		);
	}

	/** Tentativas por dia (no fuso do site) nos últimos $dias dias. */
	public static function serie_diaria( $dias = 14, $app_id = 0 ) {
		global $wpdb;
		$offset = (int) round( (float) get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS );
		$desde  = gmdate( 'Y-m-d H:i:s', strtotime( gmdate( 'Y-m-d', time() + $offset ) . ' 00:00:00' ) - ( $dias - 1 ) * DAY_IN_SECONDS - $offset );
		$sql    = 'SELECT DATE(DATE_ADD(criado_em, INTERVAL %d SECOND)) AS dia, SUM(sucesso = 1) AS ok, SUM(sucesso = 0) AS falha FROM ' . Aut2x_DB::logs() . ' WHERE criado_em >= %s';
		$args   = array( $offset, $desde );
		if ( $app_id ) {
			$sql   .= ' AND app_id = %d';
			$args[] = (int) $app_id;
		}
		$sql   .= ' GROUP BY dia';
		$rows   = $wpdb->get_results( $wpdb->prepare( $sql, $args ), OBJECT_K );
		$serie  = array();
		for ( $i = $dias - 1; $i >= 0; $i-- ) {
			$d       = gmdate( 'Y-m-d', time() + $offset - $i * DAY_IN_SECONDS );
			$serie[] = array(
				'dia'   => $d,
				'ok'    => isset( $rows[ $d ] ) ? (int) $rows[ $d ]->ok : 0,
				'falha' => isset( $rows[ $d ] ) ? (int) $rows[ $d ]->falha : 0,
			);
		}
		return $serie;
	}

	/** Resumo por aplicação no período. */
	public static function resumo_por_app( $dias = 7 ) {
		global $wpdb;
		$desde = gmdate( 'Y-m-d H:i:s', time() - $dias * DAY_IN_SECONDS );
		$ta    = Aut2x_DB::apps();
		$tl    = Aut2x_DB::logs();
		$tu    = Aut2x_DB::usuarios();
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT a.*,
				 (SELECT COUNT(*) FROM $tu u WHERE u.app_id = a.id) AS usuarios,
				 (SELECT COUNT(*) FROM $tu u WHERE u.app_id = a.id AND u.ativo = 1) AS usuarios_ativos,
				 (SELECT SUM(l.sucesso = 1) FROM $tl l WHERE l.app_id = a.id AND l.criado_em >= %s) AS ok,
				 (SELECT SUM(l.sucesso = 0) FROM $tl l WHERE l.app_id = a.id AND l.criado_em >= %s) AS falha
				 FROM $ta a ORDER BY a.ativa DESC, a.nome ASC",
				$desde,
				$desde
			)
		);
	}

	public static function limpar_logs_antigos() {
		global $wpdb;
		$dias = (int) get_option( 'aut2x_retencao_dias', 180 );
		if ( $dias <= 0 ) {
			return 0;
		}
		$ate = gmdate( 'Y-m-d H:i:s', time() - $dias * DAY_IN_SECONDS );
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Aut2x_DB::logs() . ' WHERE criado_em < %s', $ate ) );
	}
}
