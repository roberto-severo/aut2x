<?php
/**
 * Regras de negócio do Aut2x: aplicações, chaves, usuários, autenticação e logs.
 */
class Aut2x_Core {

	const JANELA_BLOQUEIO_MIN = 15;
	const LIMITE_CHAVE_IP     = 30;
	const LIMITE_ADMIN_IP     = 10;
	const LIMITE_PAINEL_IP    = 10;
	const CORES               = array( '#0f766e', '#7c3aed', '#c2410c', '#2563eb', '#be185d', '#4d7c0f', '#475569' );
	const MOTIVOS_USUARIO     = array( 'Senha incorreta', 'Usuário inexistente', 'Usuário inativo' );

	/* ------------------------------------------------------------------ util */

	public static function agora() {
		return gmdate( 'Y-m-d H:i:s' );
	}

	public static function antes( $segundos ) {
		return gmdate( 'Y-m-d H:i:s', time() - (int) $segundos );
	}

	public static function iso( $mysql ) {
		return $mysql ? str_replace( ' ', 'T', $mysql ) . 'Z' : null;
	}

	public static function texto( $v, $max ) {
		$v = is_scalar( $v ) ? (string) $v : '';
		$v = trim( preg_replace( '/\s+/u', ' ', strip_tags( $v ) ) );
		return mb_substr( $v, 0, $max, 'UTF-8' );
	}

	public static function booleano( $v ) {
		if ( is_bool( $v ) ) {
			return $v;
		}
		return in_array( strtolower( trim( (string) $v ) ), array( '1', 'true', 'sim', 'on', 'yes' ), true );
	}

	public static function slug( $v ) {
		$v = is_scalar( $v ) ? (string) $v : '';
		$v = strtr(
			$v,
			array(
				'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'ê' => 'e', 'è' => 'e', 'ë' => 'e',
				'í' => 'i', 'î' => 'i', 'ì' => 'i', 'ï' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ò' => 'o', 'ö' => 'o',
				'ú' => 'u', 'û' => 'u', 'ù' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n',
				'Á' => 'a', 'À' => 'a', 'Â' => 'a', 'Ã' => 'a', 'É' => 'e', 'Ê' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ô' => 'o',
				'Õ' => 'o', 'Ú' => 'u', 'Ç' => 'c',
			)
		);
		$v = strtolower( $v );
		$v = preg_replace( '/[^a-z0-9]+/', '-', $v );
		return substr( trim( $v, '-' ), 0, 60 );
	}

	public static function ip_cliente() {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
		$cab = (string) Aut2x_Db::opcao( 'cabecalho_ip', '' );
		if ( '' !== $cab ) {
			$k = 'HTTP_' . strtoupper( str_replace( '-', '_', $cab ) );
			if ( ! empty( $_SERVER[ $k ] ) ) {
				$cand = trim( explode( ',', (string) $_SERVER[ $k ] )[0] );
				if ( filter_var( $cand, FILTER_VALIDATE_IP ) ) {
					$ip = $cand;
				}
			}
		}
		return substr( $ip, 0, 45 );
	}

	public static function normalizar_usuario( $usuario ) {
		return mb_strtolower( trim( is_scalar( $usuario ) ? (string) $usuario : '' ), 'UTF-8' );
	}

	private static function hash_ficticio() {
		$h = Aut2x_Db::opcao( 'hash_ficticio' );
		if ( ! $h ) {
			$h = password_hash( bin2hex( random_bytes( 16 ) ), PASSWORD_DEFAULT );
			Aut2x_Db::salvar_opcao( 'hash_ficticio', $h );
		}
		return $h;
	}

	/* ---------------------------------------------------------------- chaves */

	public static function hash_chave( $chave ) {
		return hash( 'sha256', (string) $chave );
	}

	public static function nova_chave_admin() {
		$chave = 'a2xadm_' . bin2hex( random_bytes( 20 ) );
		Aut2x_Db::salvar_opcao( 'admin_chave_hash', self::hash_chave( $chave ) );
		Aut2x_Db::salvar_opcao( 'admin_chave_fim', substr( $chave, -4 ) );
		Aut2x_Db::salvar_opcao( 'admin_chave_criada_em', self::agora() );
		return $chave;
	}

	public static function revogar_chave_admin() {
		foreach ( array( 'admin_chave_hash', 'admin_chave_fim', 'admin_chave_criada_em' ) as $o ) {
			Aut2x_Db::apagar_opcao( $o );
		}
	}

	public static function info_chave_admin() {
		$fim = (string) Aut2x_Db::opcao( 'admin_chave_fim', '' );
		return array(
			'ativa'     => '' !== $fim,
			'fim'       => $fim,
			'criada_em' => self::iso( Aut2x_Db::opcao( 'admin_chave_criada_em' ) ),
		);
	}

	public static function chave_admin_valida( $chave ) {
		$hash = (string) Aut2x_Db::opcao( 'admin_chave_hash', '' );
		if ( '' === $hash || ! is_string( $chave ) || ! preg_match( '/^a2xadm_[0-9a-f]{40}$/', $chave ) ) {
			return false;
		}
		return hash_equals( $hash, self::hash_chave( $chave ) );
	}

	/* ----------------------------------------------------------- aplicações */

	public static function formatar_app( $a ) {
		if ( ! $a ) {
			return null;
		}
		return array(
			'id'              => (int) $a->id,
			'slug'            => $a->slug,
			'nome'            => $a->nome,
			'descricao'       => $a->descricao,
			'cor'             => $a->cor,
			'ativa'           => (bool) $a->ativa,
			'tem_chave'       => ! empty( $a->chave_hash ),
			'chave_fim'       => $a->chave_hash ? $a->chave_fim : '',
			'chave_criada_em' => self::iso( $a->chave_criada_em ),
			'criada_em'       => self::iso( $a->criada_em ),
			'permissoes'      => Aut2x_Permissoes::catalogo( $a->id ),
			'login_email'     => (bool) $a->login_email,
			'cadastro'        => array( 'aberto' => (bool) $a->cadastro_aberto, 'aprovacao' => (bool) $a->cadastro_aprovacao, 'confirma_email' => (bool) $a->cadastro_confirma ),
		);
	}

	public static function listar_apps() {
		return Aut2x_Db::todos( 'SELECT * FROM a2x_apps ORDER BY ativa DESC, nome ASC' );
	}

	/** Aceita id numérico ou slug. */
	public static function obter_app( $ref ) {
		if ( is_int( $ref ) || ( is_string( $ref ) && ctype_digit( $ref ) ) ) {
			return Aut2x_Db::um( 'SELECT * FROM a2x_apps WHERE id = ?', array( (int) $ref ) );
		}
		$s = self::slug( $ref );
		return '' === $s ? null : Aut2x_Db::um( 'SELECT * FROM a2x_apps WHERE slug = ?', array( $s ) );
	}

	public static function exigir_app( $ref ) {
		$a = self::obter_app( $ref );
		if ( ! $a ) {
			throw new Aut2x_Erro( 'app_nao_encontrada', 'Aplicação não encontrada.', 404 );
		}
		return $a;
	}

	public static function app_por_chave( $chave ) {
		if ( ! is_string( $chave ) || ! preg_match( '/^a2x_[0-9a-f]{40}$/', $chave ) ) {
			return null;
		}
		$hash = self::hash_chave( $chave );
		$a    = Aut2x_Db::um( 'SELECT * FROM a2x_apps WHERE chave_hash = ?', array( $hash ) );
		return ( $a && hash_equals( $a->chave_hash, $hash ) ) ? $a : null;
	}

	private static function cor( $v ) {
		$v = is_scalar( $v ) ? strtolower( trim( (string) $v ) ) : '';
		return preg_match( '/^#[0-9a-f]{6}$/', $v ) ? $v : null;
	}

	/** @return array [app, chave em texto] */
	public static function criar_app( $d ) {
		$nome = self::texto( isset( $d['nome'] ) ? $d['nome'] : '', 100 );
		if ( '' === $nome ) {
			throw new Aut2x_Erro( 'nome_invalido', 'Informe o nome da aplicação (até 100 caracteres).' );
		}
		$slug = self::slug( ! empty( $d['slug'] ) ? $d['slug'] : $nome );
		if ( '' === $slug || ctype_digit( $slug ) ) {
			throw new Aut2x_Erro( 'slug_invalido', 'Identificador inválido: use letras, números e hífens.' );
		}
		if ( Aut2x_Db::um( 'SELECT id FROM a2x_apps WHERE slug = ?', array( $slug ) ) ) {
			throw new Aut2x_Erro( 'app_existente', 'Já existe uma aplicação com o identificador "' . $slug . '".', 409 );
		}
		$cor = self::cor( isset( $d['cor'] ) ? $d['cor'] : '' );
		if ( ! $cor ) {
			$cor = self::CORES[ (int) Aut2x_Db::valor( 'SELECT COUNT(*) FROM a2x_apps' ) % count( self::CORES ) ];
		}
		$chave = 'a2x_' . bin2hex( random_bytes( 20 ) );
		$id    = Aut2x_Db::inserir(
			'a2x_apps',
			array(
				'slug'            => $slug,
				'nome'            => $nome,
				'descricao'       => self::texto( isset( $d['descricao'] ) ? $d['descricao'] : '', 255 ),
				'cor'             => $cor,
				'chave_hash'      => self::hash_chave( $chave ),
				'chave_fim'       => substr( $chave, -4 ),
				'chave_criada_em' => self::agora(),
				'ativa'           => 1,
				'login_email'     => isset( $d['login_email'] ) && self::booleano( $d['login_email'] ) ? 1 : 0,
				'criada_em'       => self::agora(),
			)
		);
		Aut2x_Permissoes::salvar_catalogo( $id, array( 'permissoes' => Aut2x_Permissoes::modelo() ) );
		return array( self::obter_app( $id ), $chave );
	}

	public static function atualizar_app( $ref, $d ) {
		$a = self::exigir_app( $ref );
		$c = array();
		if ( isset( $d['nome'] ) ) {
			$c['nome'] = self::texto( $d['nome'], 100 );
			if ( '' === $c['nome'] ) {
				throw new Aut2x_Erro( 'nome_invalido', 'Informe o nome da aplicação (até 100 caracteres).' );
			}
		}
		if ( isset( $d['descricao'] ) ) {
			$c['descricao'] = self::texto( $d['descricao'], 255 );
		}
		if ( isset( $d['cor'] ) ) {
			$c['cor'] = self::cor( $d['cor'] );
			if ( ! $c['cor'] ) {
				throw new Aut2x_Erro( 'cor_invalida', 'Cor inválida: use o formato #RRGGBB.' );
			}
		}
		if ( isset( $d['ativa'] ) ) {
			$c['ativa'] = self::booleano( $d['ativa'] ) ? 1 : 0;
		}
		if ( isset( $d['login_email'] ) ) {
			$c['login_email'] = self::booleano( $d['login_email'] ) ? 1 : 0;
		}
		if ( $c ) {
			Aut2x_Db::atualizar( 'a2x_apps', $c, $a->id );
		}
		return self::obter_app( (int) $a->id );
	}

	/** @return array [app, chave em texto] */
	public static function nova_chave_app( $ref ) {
		$a     = self::exigir_app( $ref );
		$chave = 'a2x_' . bin2hex( random_bytes( 20 ) );
		Aut2x_Db::atualizar(
			'a2x_apps',
			array(
				'chave_hash'      => self::hash_chave( $chave ),
				'chave_fim'       => substr( $chave, -4 ),
				'chave_criada_em' => self::agora(),
			),
			$a->id
		);
		return array( self::obter_app( (int) $a->id ), $chave );
	}

	public static function revogar_chave_app( $ref ) {
		$a = self::exigir_app( $ref );
		Aut2x_Db::q( "UPDATE a2x_apps SET chave_hash = NULL, chave_fim = '' WHERE id = ?", array( $a->id ) );
		return self::obter_app( (int) $a->id );
	}

	/* ------------------------------------------------------------- usuários */

	public static function formatar_usuario( $u, $slug = null, $permissoes = null ) {
		if ( ! $u ) {
			return null;
		}
		if ( null === $slug ) {
			$slug = isset( $u->app_slug ) ? $u->app_slug : Aut2x_Db::valor( 'SELECT slug FROM a2x_apps WHERE id = ?', array( $u->app_id ) );
		}
		if ( null === $permissoes ) {
			$permissoes = Aut2x_Permissoes::de_usuario( $u->id );
		}
		return array(
			'id'            => (int) $u->id,
			'usuario'       => $u->usuario,
			'aplicacao'     => $slug,
			'email'         => $u->email,
			'celular'       => $u->celular,
			'ativo'         => (bool) $u->ativo,
			'criado_em'     => self::iso( $u->criado_em ),
			'atualizado_em' => self::iso( $u->atualizado_em ),
			'ultimo_acesso' => self::iso( $u->ultimo_acesso ),
			'permissoes'    => $permissoes,
		);
	}

	public static function obter_usuario( $id ) {
		return Aut2x_Db::um( 'SELECT u.*, a.slug AS app_slug, a.nome AS app_nome, a.cor AS app_cor FROM a2x_usuarios u JOIN a2x_apps a ON a.id = u.app_id WHERE u.id = ?', array( (int) $id ) );
	}

	public static function exigir_usuario( $id ) {
		$u = self::obter_usuario( $id );
		if ( ! $u ) {
			throw new Aut2x_Erro( 'usuario_nao_encontrado', 'Usuário não encontrado.', 404 );
		}
		return $u;
	}

	/** @return array [linhas, total] */
	public static function listar_usuarios( $f = array() ) {
		$w = array( '1=1' );
		$p = array();
		if ( ! empty( $f['app_id'] ) ) {
			$w[] = 'u.app_id = ?';
			$p[] = (int) $f['app_id'];
		}
		if ( isset( $f['ativo'] ) && '' !== $f['ativo'] && null !== $f['ativo'] ) {
			$w[] = 'u.ativo = ?';
			$p[] = self::booleano( $f['ativo'] ) ? 1 : 0;
		}
		if ( isset( $f['busca'] ) && '' !== trim( (string) $f['busca'] ) ) {
			$b   = '%' . addcslashes( self::normalizar_usuario( $f['busca'] ), '%_\\' ) . '%';
			$n   = preg_replace( '/\D+/', '', (string) $f['busca'] );
			$w[] = '(u.usuario LIKE ? OR u.email LIKE ?' . ( strlen( $n ) >= 4 ? ' OR u.celular LIKE ?' : '' ) . ')';
			array_push( $p, $b, $b );
			if ( strlen( $n ) >= 4 ) {
				$p[] = '%' . $n . '%';
			}
		}
		$lim   = isset( $f['limite'] ) ? max( 1, min( 500, (int) $f['limite'] ) ) : 100;
		$off   = isset( $f['offset'] ) ? max( 0, (int) $f['offset'] ) : 0;
		$where = implode( ' AND ', $w );
		$total = (int) Aut2x_Db::valor( "SELECT COUNT(*) FROM a2x_usuarios u WHERE $where", $p );
		$rows  = Aut2x_Db::todos( "SELECT u.*, a.slug AS app_slug, a.nome AS app_nome, a.cor AS app_cor FROM a2x_usuarios u JOIN a2x_apps a ON a.id = u.app_id WHERE $where ORDER BY a.nome, u.usuario LIMIT $lim OFFSET $off", $p );
		return array( $rows, $total );
	}

	public static function validar_nome_usuario( $usuario ) {
		if ( ! preg_match( '/^[a-z0-9][a-z0-9._@-]{1,59}$/', $usuario ) ) {
			throw new Aut2x_Erro( 'usuario_invalido', 'Nome de usuário inválido: de 2 a 60 caracteres, só letras sem acento, números e . _ @ -' );
		}
	}

	public static function validar_senha( $senha ) {
		$n = strlen( (string) $senha );
		if ( $n < 8 || $n > 200 ) {
			throw new Aut2x_Erro( 'senha_invalida', 'A senha precisa ter de 8 a 200 caracteres.' );
		}
	}

	/** Valida e normaliza. '' vira null (sem e-mail). */
	public static function email( $v ) {
		$v = is_scalar( $v ) ? mb_strtolower( trim( (string) $v ), 'UTF-8' ) : '';
		if ( '' === $v ) {
			return null;
		}
		if ( strlen( $v ) > 190 || ! filter_var( $v, FILTER_VALIDATE_EMAIL ) ) {
			throw new Aut2x_Erro( 'email_invalido', 'E-mail inválido.' );
		}
		return $v;
	}

	/** Mesma caixa, mesma chave: ignora o "+apelido" e, no Gmail, os pontos. */
	public static function email_chave( $email ) {
		if ( null === $email ) {
			return null;
		}
		list( $nome, $dominio ) = explode( '@', $email, 2 );
		$base = explode( '+', $nome )[0];
		$nome = '' === $base ? $nome : $base;
		if ( in_array( $dominio, array( 'gmail.com', 'googlemail.com' ), true ) ) {
			$nome    = str_replace( '.', '', $nome );
			$dominio = 'gmail.com';
		}
		return $nome . '@' . $dominio;
	}

	/** Celular com DDD (Brasil) ou número internacional começando com +. '' vira null. */
	public static function celular( $v ) {
		$v = is_scalar( $v ) ? trim( (string) $v ) : '';
		if ( '' === $v ) {
			return null;
		}
		$n = preg_replace( '/\D+/', '', $v );
		if ( '+' !== $v[0] ) {
			$n = '55' . ltrim( $n, '0' );
		}
		$ok = 0 === strpos( $n, '55' ) ? preg_match( '/^55[1-9][1-9]9\d{8}$/', $n ) : preg_match( '/^[1-9]\d{7,14}$/', $n );
		if ( ! $ok ) {
			throw new Aut2x_Erro( 'celular_invalido', 'Celular inválido: informe o DDD e os 9 dígitos, por exemplo (11) 99999-8888.' );
		}
		return '+' . $n;
	}

	private static function exigir_email_livre( $app_id, $email, $menos_id = 0 ) {
		if ( null !== $email && Aut2x_Db::um( 'SELECT id FROM a2x_usuarios WHERE app_id = ? AND email_chave = ? AND id <> ?', array( $app_id, self::email_chave( $email ), $menos_id ) ) ) {
			throw new Aut2x_Erro( 'email_existente', 'Já existe um usuário com este e-mail nesta aplicação.', 409 );
		}
	}

	public static function criar_usuario( $app_ref, $usuario, $senha, $ativo = true, $autorizacao = array(), $contato = array() ) {
		$a       = self::exigir_app( $app_ref );
		$usuario = self::normalizar_usuario( $usuario );
		self::validar_nome_usuario( $usuario );
		self::validar_senha( $senha );
		if ( Aut2x_Db::um( 'SELECT id FROM a2x_usuarios WHERE app_id = ? AND usuario = ?', array( $a->id, $usuario ) ) ) {
			throw new Aut2x_Erro( 'usuario_existente', 'O usuário "' . $usuario . '" já existe em ' . $a->nome . '.', 409 );
		}
		$ids   = Aut2x_Permissoes::ids_do_pedido( $a->id, $autorizacao );
		$email = self::email( isset( $contato['email'] ) ? $contato['email'] : '' );
		$cel   = self::celular( isset( $contato['celular'] ) ? $contato['celular'] : '' );
		self::exigir_email_livre( $a->id, $email );
		$linha = array(
			'app_id'        => $a->id,
			'usuario'       => $usuario,
			'senha_hash'    => password_hash( (string) $senha, PASSWORD_DEFAULT ),
			'email'         => $email,
			'email_chave'   => self::email_chave( $email ),
			'celular'       => $cel,
			'ativo'         => $ativo ? 1 : 0,
			'criado_em'     => self::agora(),
			'atualizado_em' => self::agora(),
		);
		$id = Aut2x_Db::transacao(
			function () use ( $linha, $ids ) {
				$id = Aut2x_Db::inserir( 'a2x_usuarios', $linha );
				Aut2x_Permissoes::gravar_do_usuario( $id, $ids ? $ids : array() );
				return $id;
			}
		);
		return self::obter_usuario( $id );
	}

	public static function atualizar_usuario( $id, $d ) {
		$u = self::exigir_usuario( $id );
		$c = array();
		if ( isset( $d['senha'] ) && '' !== $d['senha'] ) {
			self::validar_senha( $d['senha'] );
			$c['senha_hash'] = password_hash( (string) $d['senha'], PASSWORD_DEFAULT );
		}
		if ( isset( $d['ativo'] ) ) {
			$c['ativo'] = self::booleano( $d['ativo'] ) ? 1 : 0;
		}
		if ( isset( $d['usuario'] ) ) {
			$novo = self::normalizar_usuario( $d['usuario'] );
			if ( $novo !== $u->usuario ) {
				self::validar_nome_usuario( $novo );
				if ( Aut2x_Db::um( 'SELECT id FROM a2x_usuarios WHERE app_id = ? AND usuario = ? AND id <> ?', array( $u->app_id, $novo, $u->id ) ) ) {
					throw new Aut2x_Erro( 'usuario_existente', 'Já existe um usuário "' . $novo . '" nesta aplicação.', 409 );
				}
				$c['usuario'] = $novo;
			}
		}
		if ( array_key_exists( 'email', $d ) ) {
			$c['email']       = self::email( $d['email'] );
			$c['email_chave'] = self::email_chave( $c['email'] );
			self::exigir_email_livre( $u->app_id, $c['email'], $u->id );
		}
		if ( array_key_exists( 'celular', $d ) ) {
			$c['celular'] = self::celular( $d['celular'] );
		}
		$ids = Aut2x_Permissoes::ids_do_pedido( $u->app_id, $d );
		if ( $c || null !== $ids ) {
			$c['atualizado_em'] = self::agora();
			Aut2x_Db::transacao(
				function () use ( $c, $ids, $u ) {
					Aut2x_Db::atualizar( 'a2x_usuarios', $c, $u->id );
					if ( null !== $ids ) {
						Aut2x_Permissoes::gravar_do_usuario( $u->id, $ids );
					}
				}
			);
		}
		return self::obter_usuario( (int) $u->id );
	}

	public static function excluir_usuario( $id ) {
		$u = self::exigir_usuario( $id );
		Aut2x_Db::q( 'DELETE FROM a2x_usuarios WHERE id = ?', array( $u->id ) );
		return $u;
	}

	/* -------------------------------------------------------- autenticação */

	/**
	 * Confere usuário e senha numa aplicação já identificada.
	 * @return array ok, status, erro, motivo, usuario
	 */
	public static function autenticar( $app, $usuario, $senha, $origem = 'api' ) {
		$ip      = self::ip_cliente();
		$usuario = self::normalizar_usuario( $usuario );
		$senha   = is_scalar( $senha ) ? (string) $senha : '';
		$nomeLog = '' === $usuario ? '(vazio)' : mb_substr( $usuario, 0, 60, 'UTF-8' );

		if ( ! $app || ! $app->ativa || empty( $app->chave_hash ) ) {
			$motivo = ! $app ? 'Chave de API inválida' : ( ! $app->ativa ? 'Aplicação desativada' : 'Chave de API revogada' );
			self::log( $app ? $app->id : null, $nomeLog, false, $motivo, $ip, $origem );
			return array( 'ok' => false, 'status' => 403, 'erro' => 'chave_invalida', 'motivo' => $motivo );
		}
		if ( '' === $usuario || '' === $senha ) {
			self::log( $app->id, $nomeLog, false, 'Usuário ou senha em branco', $ip, $origem );
			return array( 'ok' => false, 'status' => 401, 'erro' => 'credenciais_invalidas', 'motivo' => 'Usuário ou senha em branco' );
		}
		if ( self::usuario_bloqueado( $app->id, $nomeLog ) ) {
			self::log( $app->id, $nomeLog, false, 'Bloqueado: excesso de tentativas', $ip, $origem );
			return array( 'ok' => false, 'status' => 429, 'erro' => 'muitas_tentativas', 'motivo' => 'Bloqueado: excesso de tentativas' );
		}

		$u = Aut2x_Db::um( 'SELECT * FROM a2x_usuarios WHERE app_id = ? AND usuario = ?', array( $app->id, $usuario ) );
		if ( ! $u ) {
			password_verify( $senha, self::hash_ficticio() ); // mesmo tempo de resposta
			$motivo = 'Usuário inexistente';
		} elseif ( ! password_verify( $senha, $u->senha_hash ) ) {
			$motivo = 'Senha incorreta';
		} elseif ( ! $u->ativo ) {
			$motivo = 'Usuário inativo';
		} else {
			$motivo = '';
		}
		if ( '' !== $motivo ) {
			self::log( $app->id, $nomeLog, false, $motivo, $ip, $origem );
			return array( 'ok' => false, 'status' => 401, 'erro' => 'credenciais_invalidas', 'motivo' => $motivo );
		}

		$c = array( 'ultimo_acesso' => self::agora() );
		if ( password_needs_rehash( $u->senha_hash, PASSWORD_DEFAULT ) ) {
			$c['senha_hash'] = password_hash( $senha, PASSWORD_DEFAULT );
		}
		Aut2x_Db::atualizar( 'a2x_usuarios', $c, $u->id );
		self::log( $app->id, $u->usuario, true, '', $ip, $origem );
		return array( 'ok' => true, 'status' => 200, 'erro' => null, 'motivo' => '', 'usuario' => $u );
	}

	/** Falhas seguidas do mesmo usuário na mesma aplicação, desde o último sucesso, na janela de bloqueio. */
	public static function usuario_bloqueado( $app_id, $usuario ) {
		$limite = (int) Aut2x_Db::opcao( 'limite_tentativas', 10 );
		if ( $limite <= 0 ) {
			return false;
		}
		$desde  = self::antes( self::JANELA_BLOQUEIO_MIN * 60 );
		$ult_ok = (int) Aut2x_Db::valor( 'SELECT MAX(id) FROM a2x_logs WHERE app_id = ? AND usuario = ? AND sucesso = 1 AND criado_em >= ?', array( $app_id, $usuario, $desde ) );
		$falhas = (int) Aut2x_Db::valor(
			'SELECT COUNT(*) FROM a2x_logs WHERE app_id = ? AND usuario = ? AND sucesso = 0 AND criado_em >= ? AND id > ? AND motivo IN (?, ?, ?)',
			array_merge( array( $app_id, $usuario, $desde, $ult_ok ), self::MOTIVOS_USUARIO )
		);
		return $falhas >= $limite;
	}

	/** Bloqueio por IP para chaves erradas e logins errados no painel. */
	public static function ip_bloqueado( $ip, $motivo, $limite ) {
		$n = (int) Aut2x_Db::valor( 'SELECT COUNT(*) FROM a2x_logs WHERE ip = ? AND sucesso = 0 AND criado_em >= ? AND motivo = ?', array( $ip, self::antes( self::JANELA_BLOQUEIO_MIN * 60 ), $motivo ) );
		return $n >= $limite;
	}

	/* ----------------------------------------------------------------- logs */

	public static function log( $app_id, $usuario, $sucesso, $motivo, $ip, $origem = 'api' ) {
		Aut2x_Db::inserir(
			'a2x_logs',
			array(
				'criado_em' => self::agora(),
				'app_id'    => $app_id ? (int) $app_id : null,
				'usuario'   => mb_substr( (string) $usuario, 0, 60, 'UTF-8' ),
				'sucesso'   => $sucesso ? 1 : 0,
				'motivo'    => mb_substr( (string) $motivo, 0, 80, 'UTF-8' ),
				'ip'        => substr( (string) $ip, 0, 45 ),
				'origem'    => substr( (string) $origem, 0, 10 ),
			)
		);
	}

	private static function filtros_logs( $f ) {
		$w = array( '1=1' );
		$p = array();
		if ( ! empty( $f['app_id'] ) ) {
			$w[] = 'l.app_id = ?';
			$p[] = (int) $f['app_id'];
		}
		if ( isset( $f['resultado'] ) && '' !== $f['resultado'] && null !== $f['resultado'] ) {
			$w[] = 'l.sucesso = ?';
			$p[] = self::booleano( $f['resultado'] ) ? 1 : 0;
		}
		if ( ! empty( $f['dias'] ) ) {
			$w[] = 'l.criado_em >= ?';
			$p[] = self::antes( (int) $f['dias'] * 86400 );
		}
		if ( isset( $f['busca'] ) && '' !== trim( (string) $f['busca'] ) ) {
			$like = '%' . addcslashes( trim( (string) $f['busca'] ), '%_\\' ) . '%';
			$w[]  = '(l.usuario LIKE ? OR l.ip LIKE ?)';
			$p[]  = $like;
			$p[]  = $like;
		}
		return array( implode( ' AND ', $w ), $p );
	}

	/** @return array [linhas, total] */
	public static function consultar_logs( $f = array(), $limite = 50, $offset = 0 ) {
		list( $w, $p ) = self::filtros_logs( $f );
		$lim   = max( 1, min( 10000, (int) $limite ) );
		$off   = max( 0, (int) $offset );
		$total = (int) Aut2x_Db::valor( "SELECT COUNT(*) FROM a2x_logs l WHERE $w", $p );
		$rows  = Aut2x_Db::todos( "SELECT l.*, a.slug AS app_slug, a.nome AS app_nome, a.cor AS app_cor FROM a2x_logs l LEFT JOIN a2x_apps a ON a.id = l.app_id WHERE $w ORDER BY l.criado_em DESC, l.id DESC LIMIT $lim OFFSET $off", $p );
		return array( $rows, $total );
	}

	public static function totais_logs( $f = array() ) {
		list( $w, $p ) = self::filtros_logs( $f );
		$r = Aut2x_Db::um( "SELECT SUM(l.sucesso = 1) AS ok, SUM(l.sucesso = 0) AS falha, COUNT(DISTINCT CASE WHEN l.sucesso = 1 THEN CONCAT(l.app_id, ':', l.usuario) END) AS usuarios FROM a2x_logs l WHERE $w", $p );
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
			'aplicacao' => $l->app_slug,
			'app_nome'  => $l->app_nome,
			'app_cor'   => $l->app_cor,
			'usuario'   => $l->usuario,
			'sucesso'   => (bool) $l->sucesso,
			'motivo'    => $l->motivo,
			'ip'        => $l->ip,
			'origem'    => $l->origem,
		);
	}

	/** Tentativas por dia, no fuso da configuração, nos últimos $dias dias. */
	public static function serie_diaria( $dias = 14, $app_id = 0 ) {
		$tz     = new DateTimeZone( (string) aut2x_config( 'fuso', 'America/Sao_Paulo' ) );
		$agora  = new DateTime( 'now', $tz );
		$offset = $tz->getOffset( $agora );
		$ini    = new DateTime( $agora->format( 'Y-m-d' ) . ' 00:00:00', $tz );
		$ini->modify( '-' . ( $dias - 1 ) . ' days' );
		$ini->setTimezone( new DateTimeZone( 'UTC' ) );
		$sql = 'SELECT DATE(DATE_ADD(criado_em, INTERVAL ? SECOND)) AS dia, SUM(sucesso = 1) AS ok, SUM(sucesso = 0) AS falha FROM a2x_logs WHERE criado_em >= ?';
		$p   = array( $offset, $ini->format( 'Y-m-d H:i:s' ) );
		if ( $app_id ) {
			$sql .= ' AND app_id = ?';
			$p[]  = (int) $app_id;
		}
		$idx = array();
		foreach ( Aut2x_Db::todos( $sql . ' GROUP BY dia', $p ) as $r ) {
			$idx[ $r->dia ] = $r;
		}
		$serie = array();
		for ( $i = $dias - 1; $i >= 0; $i-- ) {
			$d       = ( clone $agora )->modify( "-$i days" )->format( 'Y-m-d' );
			$serie[] = array(
				'dia'   => $d,
				'ok'    => isset( $idx[ $d ] ) ? (int) $idx[ $d ]->ok : 0,
				'falha' => isset( $idx[ $d ] ) ? (int) $idx[ $d ]->falha : 0,
			);
		}
		return $serie;
	}

	public static function resumo_por_app( $dias = 7 ) {
		$desde = self::antes( $dias * 86400 );
		return Aut2x_Db::todos(
			'SELECT a.*,
			 (SELECT COUNT(*) FROM a2x_usuarios u WHERE u.app_id = a.id) AS usuarios,
			 (SELECT COUNT(*) FROM a2x_usuarios u WHERE u.app_id = a.id AND u.ativo = 1) AS usuarios_ativos,
			 (SELECT COUNT(*) FROM a2x_logs l WHERE l.app_id = a.id AND l.criado_em >= ? AND l.sucesso = 1) AS ok,
			 (SELECT COUNT(*) FROM a2x_logs l WHERE l.app_id = a.id AND l.criado_em >= ? AND l.sucesso = 0) AS falha
			 FROM a2x_apps a ORDER BY a.ativa DESC, a.nome ASC',
			array( $desde, $desde )
		);
	}

	/** Apaga logs antigos no máximo uma vez por dia (hospedagem compartilhada não tem cron garantido). */
	public static function limpeza_diaria() {
		$ultima = (int) Aut2x_Db::opcao( 'ultima_limpeza', 0 );
		if ( time() - $ultima < 86400 ) {
			return;
		}
		Aut2x_Db::salvar_opcao( 'ultima_limpeza', time() );
		Aut2x_Cadastro::limpar();
		$dias = (int) Aut2x_Db::opcao( 'retencao_dias', 180 );
		if ( $dias > 0 ) {
			Aut2x_Db::q( 'DELETE FROM a2x_logs WHERE criado_em < ?', array( self::antes( $dias * 86400 ) ) );
		}
	}
}
