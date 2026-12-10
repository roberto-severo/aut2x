<?php
/**
 * Login dos administradores no painel (sessão PHP + token CSRF).
 */
class Aut2x_Sessao {

	const MOTIVO_FALHA   = 'Login do painel falhou';
	const EXPIRA_INATIVO = 43200; // 12 horas sem uso

	private static $iniciada = false;

	public static function https() {
		return ( ! empty( $_SERVER['HTTPS'] ) && 'off' !== $_SERVER['HTTPS'] )
			|| ( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && 'https' === $_SERVER['HTTP_X_FORWARDED_PROTO'] )
			|| ( isset( $_SERVER['SERVER_PORT'] ) && 443 === (int) $_SERVER['SERVER_PORT'] );
	}

	public static function iniciar() {
		if ( self::$iniciada ) {
			return;
		}
		self::$iniciada = true;
		session_name( 'aut2x_sessao' );
		session_set_cookie_params(
			array(
				'lifetime' => 0,
				'path'     => '/',
				'secure'   => self::https(),
				'httponly' => true,
				'samesite' => 'Strict',
			)
		);
		session_start();
		if ( ! empty( $_SESSION['admin_id'] ) && time() - (int) $_SESSION['visto'] > self::EXPIRA_INATIVO ) {
			$_SESSION = array();
		}
		$_SESSION['visto'] = time();
		if ( empty( $_SESSION['csrf'] ) ) {
			$_SESSION['csrf'] = bin2hex( random_bytes( 24 ) );
		}
	}

	public static function csrf() {
		self::iniciar();
		return $_SESSION['csrf'];
	}

	public static function csrf_valido( $token ) {
		self::iniciar();
		return is_string( $token ) && '' !== $token && hash_equals( $_SESSION['csrf'], $token );
	}

	/** Administrador logado, ou null. Só abre a sessão se o navegador mandou o cookie. */
	public static function admin() {
		if ( empty( $_COOKIE['aut2x_sessao'] ) && ! self::$iniciada ) {
			return null;
		}
		self::iniciar();
		if ( empty( $_SESSION['admin_id'] ) ) {
			return null;
		}
		$a = Aut2x_Db::um( 'SELECT id, usuario, criado_em, ultimo_acesso FROM a2x_admins WHERE id = ?', array( (int) $_SESSION['admin_id'] ) );
		if ( ! $a ) {
			$_SESSION = array();
		}
		return $a;
	}

	public static function formatar( $a ) {
		return $a ? array( 'id' => (int) $a->id, 'usuario' => $a->usuario, 'ultimo_acesso' => Aut2x_Core::iso( $a->ultimo_acesso ) ) : null;
	}

	public static function instalado() {
		return (int) Aut2x_Db::valor( 'SELECT COUNT(*) FROM a2x_admins' ) > 0;
	}

	private static function logar( $admin_id ) {
		self::iniciar();
		session_regenerate_id( true );
		$_SESSION['admin_id'] = (int) $admin_id;
		$_SESSION['csrf']     = bin2hex( random_bytes( 24 ) );
		Aut2x_Db::q( 'UPDATE a2x_admins SET ultimo_acesso = ? WHERE id = ?', array( Aut2x_Core::agora(), (int) $admin_id ) );
	}

	public static function instalar( $codigo, $usuario, $senha ) {
		if ( self::instalado() ) {
			throw new Aut2x_Erro( 'ja_instalado', 'O primeiro administrador já foi criado. Entre com ele.', 409 );
		}
		$ip     = Aut2x_Core::ip_cliente();
		$config = (string) aut2x_config( 'codigo_instalacao', '' );
		if ( Aut2x_Core::ip_bloqueado( $ip, self::MOTIVO_FALHA, Aut2x_Core::LIMITE_PAINEL_IP ) ) {
			throw new Aut2x_Erro( 'muitas_tentativas', 'Muitas tentativas. Aguarde 15 minutos.', 429 );
		}
		if ( strlen( $config ) < 12 || 0 === strpos( $config, 'TROQUE' ) ) {
			throw new Aut2x_Erro( 'codigo_nao_configurado', 'Defina um codigo_instalacao no config.php (pelo menos 12 caracteres).', 400 );
		}
		if ( ! is_string( $codigo ) || ! hash_equals( $config, $codigo ) ) {
			Aut2x_Core::log( null, '(instalação)', false, self::MOTIVO_FALHA, $ip, 'painel' );
			throw new Aut2x_Erro( 'codigo_invalido', 'Código de instalação incorreto.', 403 );
		}
		$usuario = Aut2x_Core::normalizar_usuario( $usuario );
		Aut2x_Core::validar_nome_usuario( $usuario );
		if ( strlen( (string) $senha ) < 10 || strlen( (string) $senha ) > 200 ) {
			throw new Aut2x_Erro( 'senha_invalida', 'A senha do administrador precisa ter de 10 a 200 caracteres.' );
		}
		$id = Aut2x_Db::inserir(
			'a2x_admins',
			array(
				'usuario'    => $usuario,
				'senha_hash' => password_hash( (string) $senha, PASSWORD_DEFAULT ),
				'criado_em'  => Aut2x_Core::agora(),
			)
		);
		Aut2x_Core::log( null, $usuario, true, 'Primeiro administrador criado', $ip, 'painel' );
		self::logar( $id );
		return self::admin();
	}

	public static function entrar( $usuario, $senha ) {
		$ip = Aut2x_Core::ip_cliente();
		if ( Aut2x_Core::ip_bloqueado( $ip, self::MOTIVO_FALHA, Aut2x_Core::LIMITE_PAINEL_IP ) ) {
			throw new Aut2x_Erro( 'muitas_tentativas', 'Muitas tentativas erradas. Aguarde 15 minutos.', 429 );
		}
		$usuario = Aut2x_Core::normalizar_usuario( $usuario );
		$senha   = is_scalar( $senha ) ? (string) $senha : '';
		$a       = '' === $usuario ? null : Aut2x_Db::um( 'SELECT * FROM a2x_admins WHERE usuario = ?', array( $usuario ) );
		$hash    = $a ? $a->senha_hash : '$2y$10$' . str_repeat( 'a', 53 );
		$ok      = password_verify( $senha, $hash ) && $a;
		if ( ! $ok ) {
			Aut2x_Core::log( null, '' === $usuario ? '(vazio)' : $usuario, false, self::MOTIVO_FALHA, $ip, 'painel' );
			throw new Aut2x_Erro( 'credenciais_invalidas', 'Usuário ou senha incorretos.', 401 );
		}
		if ( password_needs_rehash( $a->senha_hash, PASSWORD_DEFAULT ) ) {
			Aut2x_Db::atualizar( 'a2x_admins', array( 'senha_hash' => password_hash( $senha, PASSWORD_DEFAULT ) ), $a->id );
		}
		Aut2x_Core::log( null, $usuario, true, 'Login no painel', $ip, 'painel' );
		self::logar( $a->id );
		return self::admin();
	}

	public static function sair() {
		self::iniciar();
		$_SESSION = array();
		session_regenerate_id( true );
		$_SESSION['csrf']  = bin2hex( random_bytes( 24 ) );
		$_SESSION['visto'] = time();
	}

	public static function trocar_senha( $admin, $atual, $nova ) {
		$a = Aut2x_Db::um( 'SELECT * FROM a2x_admins WHERE id = ?', array( (int) $admin->id ) );
		if ( ! $a || ! password_verify( (string) $atual, $a->senha_hash ) ) {
			throw new Aut2x_Erro( 'senha_atual_incorreta', 'A senha atual não confere.', 403 );
		}
		if ( strlen( (string) $nova ) < 10 || strlen( (string) $nova ) > 200 ) {
			throw new Aut2x_Erro( 'senha_invalida', 'A nova senha precisa ter de 10 a 200 caracteres.' );
		}
		Aut2x_Db::atualizar( 'a2x_admins', array( 'senha_hash' => password_hash( (string) $nova, PASSWORD_DEFAULT ) ), $a->id );
	}
}
