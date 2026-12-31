<?php
/**
 * Cadastro pelo próprio usuário, na página pública. Cada aplicação escolhe se a conta espera a aprovação
 * do administrador e se exige confirmar o e-mail (desligado por padrão, precisa do envio configurado).
 * Enquanto falta alguma etapa, o pedido fica em a2x_cadastros e o login não o conhece.
 */
class Aut2x_Cadastro {

	const TENTATIVAS_IP_HORA = 20; // envios do formulário, certos ou errados
	const PEDIDOS_IP_HORA    = 3;  // contas pedidas pela mesma conexão
	const PEDIDOS_APP_DIA    = 30; // contas pedidas na mesma aplicação
	const VALIDADE_LINK      = 86400;
	const CAPTCHA_MINIMO     = 3;    // segundos: ninguém preenche o formulário mais rápido
	const CAPTCHA_VALIDADE   = 3600;
	const NUMEROS            = array( 'zero', 'um', 'dois', 'três', 'quatro', 'cinco', 'seis', 'sete', 'oito', 'nove' );

	/* --------------------------------------------------------------- página */

	private static function app_aberta( $ref ) {
		$a = Aut2x_Core::obter_app( $ref );
		if ( ! $a || ! $a->ativa || ! $a->cadastro_aberto || ( $a->cadastro_confirma && ! Aut2x_Email::configurado() ) ) {
			throw new Aut2x_Erro( 'cadastro_fechado', 'O cadastro não está aberto para esta aplicação.', 404 );
		}
		return $a;
	}

	public static function abrir( $ref ) {
		$a = self::app_aberta( $ref );
		return array(
			'aplicacao' => array( 'slug' => $a->slug, 'nome' => $a->nome, 'cor' => $a->cor ),
			'aprovacao' => (bool) $a->cadastro_aprovacao,
			'confirma_email' => (bool) $a->cadastro_confirma,
			'contato'   => (string) Aut2x_Db::opcao( 'contato_privacidade', '' ),
			'captcha'   => self::novo_captcha(),
		);
	}

	public static function pedir( $ref, $d ) {
		$a  = self::app_aberta( $ref );
		$ip = self::rede( Aut2x_Core::ip_cliente() );
		self::evento( 'tentativa', $a->id, $ip );
		if ( self::contar( 'tentativa', 3600, 'ip', $ip ) > self::TENTATIVAS_IP_HORA ) {
			throw new Aut2x_Erro( 'muitas_tentativas', 'Muitas tentativas. Aguarde uma hora e tente de novo.', 429 );
		}
		$ok = array( 'ok' => true, 'estado' => $a->cadastro_confirma ? 'email' : ( $a->cadastro_aprovacao ? 'aprovacao' : 'pronto' ) );
		// Campo invisível para pessoas: só robô preenche. Responde como se tivesse dado certo.
		if ( ! empty( $d['site'] ) ) {
			return $ok;
		}
		self::conferir_captcha( $d );

		$usuario = Aut2x_Core::normalizar_usuario( isset( $d['usuario'] ) ? $d['usuario'] : '' );
		$senha   = isset( $d['senha'] ) && is_scalar( $d['senha'] ) ? (string) $d['senha'] : '';
		$email   = Aut2x_Core::email( isset( $d['email'] ) ? $d['email'] : '' );
		$celular = Aut2x_Core::celular( isset( $d['celular'] ) ? $d['celular'] : '' );
		Aut2x_Core::validar_nome_usuario( $usuario );
		if ( null === $email ) {
			throw new Aut2x_Erro( 'email_invalido', 'Informe o seu e-mail.' );
		}
		if ( null === $celular ) {
			throw new Aut2x_Erro( 'celular_invalido', 'Informe o seu celular com DDD.' );
		}
		Aut2x_Core::validar_senha( $senha );
		if ( empty( $d['aceite'] ) || ! Aut2x_Core::booleano( $d['aceite'] ) ) {
			throw new Aut2x_Erro( 'aceite_obrigatorio', 'Para criar a conta, é preciso aceitar o aviso de privacidade.' );
		}
		if ( self::nome_ocupado( $a->id, $usuario ) ) {
			throw new Aut2x_Erro( 'usuario_existente', 'Este nome de usuário já está em uso. Escolha outro.', 409 );
		}

		$chave = Aut2x_Core::email_chave( $email );
		if ( ! $a->cadastro_confirma && self::email_ocupado( $a->id, $chave ) ) {
			throw new Aut2x_Erro( 'email_existente', 'Este e-mail já tem um cadastro nesta aplicação.', 409 );
		}
		self::reservar( 'pedido', $a->id, $ip );
		$linha = array(
			'app_id'      => $a->id,
			'usuario'     => $usuario,
			'senha_hash'  => password_hash( $senha, PASSWORD_DEFAULT ),
			'email'       => $email,
			'email_chave' => $chave,
			'celular'     => $celular,
			'ip'          => Aut2x_Core::ip_cliente(),
			'criado_em'   => Aut2x_Core::agora(),
		);
		$token = bin2hex( random_bytes( 24 ) );
		$linha['token_hash'] = hash( 'sha256', $token );
		if ( $a->cadastro_confirma ) {
			return self::pedir_confirmacao( $a, $linha, $token, $ok );
		}
		$r = Aut2x_Db::transacao(
			function () use ( $a, $linha ) {
				self::travar_app( $a->id );
				$id = Aut2x_Db::inserir( 'a2x_cadastros', $linha );
				return self::concluir( Aut2x_Db::um( 'SELECT * FROM a2x_cadastros WHERE id = ?', array( $id ) ) );
			}
		);
		$ok['estado'] = $r['estado'];
		self::avisar_admin( $r );
		return $ok;
	}

	/** Grava o pedido e manda o link. O pedido só segue quando a pessoa abrir o link e confirmar. */
	private static function pedir_confirmacao( $a, $linha, $token, $ok ) {
		$email   = $linha['email'];
		$usuario = $linha['usuario'];
		$chave   = $linha['email_chave'];
		// E-mail já usado: a página responde igual, e só o dono da caixa fica sabendo.
		$dono = Aut2x_Db::um( 'SELECT usuario, 1 AS pronto FROM a2x_usuarios WHERE app_id = ? AND email_chave = ?', array( $a->id, $chave ) );
		if ( ! $dono ) {
			$dono = Aut2x_Db::um( "SELECT usuario, 0 AS pronto FROM a2x_cadastros WHERE app_id = ? AND email_chave = ? AND estado = 'aprovacao'", array( $a->id, $chave ) );
		}
		if ( $dono ) {
			$enviado = self::mandar(
				$email,
				'Você já tem cadastro em ' . $a->nome,
				"Olá!\n\nAlguém pediu uma conta em {$a->nome} com este e-mail, mas ele já tem um cadastro.\n\nSeu nome de usuário: {$dono->usuario}\n"
				. ( $dono->pronto ? '' : "Situação: esperando a aprovação do administrador.\n" )
				. "\nSe não foi você, pode ignorar esta mensagem."
			);
			return self::ou_falhar( $enviado, $ok );
		}
		$id = Aut2x_Db::inserir( 'a2x_cadastros', $linha );
		// O token vai depois do #, então não aparece nos registros de acesso do servidor.
		$enviado = self::mandar(
			$email,
			'Confirme seu cadastro em ' . $a->nome,
			"Olá!\n\nRecebemos um pedido de conta em {$a->nome} com o nome de usuário \"{$usuario}\".\n\nPara confirmar que este e-mail é seu, abra o link abaixo em até 24 horas:\n\n"
			. Aut2x_Email::url() . '/cadastro/#confirmar=' . $token
			. "\n\nSe não foi você quem pediu, ignore esta mensagem: a conta não será criada e os dados serão apagados."
		);
		if ( ! $enviado ) {
			Aut2x_Db::q( 'DELETE FROM a2x_cadastros WHERE id = ?', array( $id ) );
		}
		return self::ou_falhar( $enviado, $ok );
	}

	private static function ou_falhar( $enviado, $ok ) {
		if ( ! $enviado ) {
			throw new Aut2x_Erro( 'email_indisponivel', 'Não conseguimos enviar o e-mail de confirmação agora. Tente de novo mais tarde.', 503 );
		}
		return $ok;
	}

	/* --------------------------------------------------------- confirmação */

	private static function por_token( $token, $travar = false ) {
		$c = null;
		if ( is_string( $token ) && preg_match( '/^[0-9a-f]{48}$/', $token ) ) {
			$c = Aut2x_Db::um( 'SELECT * FROM a2x_cadastros WHERE token_hash = ?' . ( $travar ? ' FOR UPDATE' : '' ), array( hash( 'sha256', $token ) ) );
		}
		if ( ! $c || ( 'email' === $c->estado && $c->criado_em < Aut2x_Core::antes( self::VALIDADE_LINK ) ) ) {
			throw new Aut2x_Erro( 'link_invalido', 'Este link expirou ou já foi usado.', 404 );
		}
		return $c;
	}

	public static function ver( $token ) {
		$c = self::por_token( $token );
		$a = Aut2x_Core::exigir_app( (int) $c->app_id );
		return array( 'estado' => $c->estado, 'usuario' => $c->usuario, 'aplicacao' => array( 'nome' => $a->nome, 'slug' => $a->slug, 'cor' => $a->cor ) );
	}

	public static function confirmar( $token ) {
		$previa = self::por_token( $token );
		$r      = Aut2x_Db::transacao(
			function () use ( $token, $previa ) {
				self::travar_app( $previa->app_id );
				return self::concluir( self::por_token( $token, true ) );
			}
		);
		self::avisar_admin( $r );
		$a = $r['app'];
		return array( 'estado' => $r['estado'], 'usuario' => $r['pedido']->usuario, 'aplicacao' => array( 'nome' => $a->nome, 'slug' => $a->slug, 'cor' => $a->cor ) );
	}

	/** Dois pedidos com o mesmo nome ou e-mail não passam juntos. Chame dentro de uma transação. */
	private static function travar_app( $app_id ) {
		Aut2x_Db::q( 'SELECT id FROM a2x_apps WHERE id = ? FOR UPDATE', array( (int) $app_id ) );
	}

	/** Passa o pedido para a etapa final: vira usuário ou entra na fila de aprovação. */
	private static function concluir( $c ) {
		$a = Aut2x_Core::exigir_app( (int) $c->app_id );
		$r = array( 'app' => $a, 'pedido' => $c, 'estado' => 'aprovacao', 'novo' => false );
		if ( 'aprovacao' === $c->estado ) {
			return $r;
		}
		if ( self::nome_ocupado( $a->id, $c->usuario ) ) {
			throw new Aut2x_Erro( 'usuario_existente', 'O nome de usuário "' . $c->usuario . '" já está em uso. Faça o cadastro com outro nome.', 409 );
		}
		if ( self::email_ocupado( $a->id, $c->email_chave ) ) {
			throw new Aut2x_Erro( 'email_existente', 'Este e-mail já tem um cadastro nesta aplicação.', 409 );
		}
		if ( ! $a->ativa || ! $a->cadastro_aberto || $a->cadastro_aprovacao ) {
			Aut2x_Db::atualizar( 'a2x_cadastros', array( 'estado' => 'aprovacao', 'confirmado_em' => Aut2x_Core::agora() ), $c->id );
			$r['novo'] = true;
			return $r;
		}
		self::virar_usuario( $c, self::iniciais( $a->id ) );
		$r['estado'] = 'pronto';
		return $r;
	}

	private static function iniciais( $app_id ) {
		$ids = array();
		foreach ( Aut2x_Permissoes::catalogo( $app_id ) as $p ) {
			if ( $p['inicial'] ) {
				$ids[] = $p['id'];
			}
		}
		return $ids;
	}

	private static function avisar_admin( $r ) {
		if ( ! $r['novo'] || '' === Aut2x_Email::avisar() ) {
			return;
		}
		$a = $r['app'];
		$c = $r['pedido'];
		self::mandar(
			Aut2x_Email::avisar(),
			'Cadastro esperando aprovação: ' . $a->nome,
			"Um novo usuário espera a sua aprovação.\n\nAplicação: {$a->nome}\nUsuário: {$c->usuario}\nE-mail: {$c->email}\nCelular: {$c->celular}\n\nAprovar ou recusar: " . Aut2x_Email::url() . '/painel/#cadastros'
		);
	}

	private static function virar_usuario( $c, $ids ) {
		$id = Aut2x_Db::inserir(
			'a2x_usuarios',
			array(
				'app_id'           => $c->app_id,
				'usuario'          => $c->usuario,
				'senha_hash'       => $c->senha_hash,
				'email'            => $c->email,
				'email_chave'      => $c->email_chave,
				'celular'          => $c->celular,
				'consentimento_em' => $c->criado_em,
				'ativo'            => 1,
				'criado_em'        => Aut2x_Core::agora(),
				'atualizado_em'    => Aut2x_Core::agora(),
			)
		);
		Aut2x_Permissoes::gravar_do_usuario( $id, $ids );
		// Apaga também os outros pedidos do mesmo e-mail que ficaram sem confirmar.
		Aut2x_Db::q( 'DELETE FROM a2x_cadastros WHERE app_id = ? AND email_chave = ?', array( $c->app_id, $c->email_chave ) );
		return $id;
	}

	private static function nome_ocupado( $app_id, $usuario ) {
		return Aut2x_Db::um( 'SELECT id FROM a2x_usuarios WHERE app_id = ? AND usuario = ?', array( $app_id, $usuario ) )
			|| Aut2x_Db::um( "SELECT id FROM a2x_cadastros WHERE app_id = ? AND usuario = ? AND estado = 'aprovacao'", array( $app_id, $usuario ) );
	}

	private static function email_ocupado( $app_id, $chave ) {
		return Aut2x_Db::um( 'SELECT id FROM a2x_usuarios WHERE app_id = ? AND email_chave = ?', array( $app_id, $chave ) )
			|| Aut2x_Db::um( "SELECT id FROM a2x_cadastros WHERE app_id = ? AND email_chave = ? AND estado = 'aprovacao'", array( $app_id, $chave ) );
	}

	/* -------------------------------------------------------------- painel */

	public static function configurar( $a, $d ) {
		$c = array();
		if ( isset( $d['aberto'] ) ) {
			$c['cadastro_aberto'] = Aut2x_Core::booleano( $d['aberto'] ) ? 1 : 0;
		}
		if ( isset( $d['aprovacao'] ) ) {
			$c['cadastro_aprovacao'] = Aut2x_Core::booleano( $d['aprovacao'] ) ? 1 : 0;
		}
		if ( isset( $d['confirma_email'] ) ) {
			$c['cadastro_confirma'] = Aut2x_Core::booleano( $d['confirma_email'] ) ? 1 : 0;
			if ( $c['cadastro_confirma'] && ! Aut2x_Email::configurado() ) {
				throw new Aut2x_Erro( 'email_nao_configurado', 'Para exigir a confirmação do e-mail, configure antes o envio no config.php.', 409 );
			}
		}
		$ids = array_key_exists( 'iniciais', $d ) ? Aut2x_Permissoes::ids_do_pedido( $a->id, array( 'permissoes' => $d['iniciais'] ) ) : null;
		Aut2x_Db::transacao(
			function () use ( $a, $c, $ids ) {
				if ( $c ) {
					Aut2x_Db::atualizar( 'a2x_apps', $c, $a->id );
				}
				if ( null !== $ids ) {
					Aut2x_Permissoes::gravar_iniciais( $a->id, $ids );
				}
			}
		);
		return Aut2x_Core::obter_app( (int) $a->id );
	}

	/** Pedidos esperando aprovação, do mais antigo ao mais novo. */
	public static function pendentes( $app_id = 0 ) {
		$sql = "SELECT c.*, a.slug, a.nome AS app_nome, a.cor AS app_cor,
			(SELECT GROUP_CONCAT(u.usuario ORDER BY u.usuario SEPARATOR ', ') FROM a2x_usuarios u WHERE u.app_id = c.app_id AND u.celular = c.celular) AS mesmo_celular,
			(SELECT COUNT(*) FROM a2x_cadastros o WHERE o.app_id = c.app_id AND o.estado = 'aprovacao' AND o.ip = c.ip) AS mesma_conexao
			FROM a2x_cadastros c JOIN a2x_apps a ON a.id = c.app_id WHERE c.estado = 'aprovacao'" . ( $app_id ? ' AND c.app_id = ?' : '' ) . ' ORDER BY c.confirmado_em, c.id LIMIT 500';
		$r   = array();
		foreach ( Aut2x_Db::todos( $sql, $app_id ? array( $app_id ) : array() ) as $c ) {
			$r[] = array(
				'id'            => (int) $c->id,
				'aplicacao'     => $c->slug,
				'app_nome'      => $c->app_nome,
				'app_cor'       => $c->app_cor,
				'usuario'       => $c->usuario,
				'email'         => $c->email,
				'celular'       => $c->celular,
				'ip'            => $c->ip,
				'criado_em'     => Aut2x_Core::iso( $c->criado_em ),
				'confirmado_em' => Aut2x_Core::iso( $c->confirmado_em ),
				'mesmo_celular' => (string) $c->mesmo_celular,
				'mesma_conexao' => (int) $c->mesma_conexao,
			);
		}
		return $r;
	}

	private static function exigir_pendente( $id, $travar = false ) {
		$c = Aut2x_Db::um( "SELECT * FROM a2x_cadastros WHERE id = ? AND estado = 'aprovacao'" . ( $travar ? ' FOR UPDATE' : '' ), array( (int) $id ) );
		if ( ! $c ) {
			throw new Aut2x_Erro( 'cadastro_nao_encontrado', 'Este pedido já foi aprovado ou recusado.', 404 );
		}
		return $c;
	}

	/** @return array [usuario, true se o e-mail de aviso saiu, null se o envio não está configurado] */
	public static function aprovar( $id, $d ) {
		$c   = self::exigir_pendente( $id );
		$ids = Aut2x_Permissoes::ids_do_pedido( $c->app_id, $d );
		if ( null === $ids ) {
			$ids = self::iniciais( $c->app_id );
		}
		$novo = Aut2x_Db::transacao(
			function () use ( $id, $c, $ids ) {
				self::travar_app( $c->app_id );
				$c = self::exigir_pendente( $id, true );
				// O administrador pode ter criado o mesmo usuário à mão enquanto o pedido esperava.
				if ( Aut2x_Db::um( 'SELECT id FROM a2x_usuarios WHERE app_id = ? AND (usuario = ? OR email_chave = ?)', array( $c->app_id, $c->usuario, $c->email_chave ) ) ) {
					throw new Aut2x_Erro( 'usuario_existente', 'Já existe um usuário com este nome ou e-mail nesta aplicação. Recuse o pedido ou altere o usuário existente.', 409 );
				}
				return self::virar_usuario( $c, $ids );
			}
		);
		$u       = Aut2x_Core::obter_usuario( $novo );
		if ( ! Aut2x_Email::configurado() ) {
			return array( $u, null );
		}
		$avisado = self::mandar(
			$u->email,
			'Sua conta em ' . $u->app_nome . ' foi aprovada',
			"Olá!\n\nSua conta em {$u->app_nome} foi aprovada. Você já pode entrar com o nome de usuário \"{$u->usuario}\" e a senha que escolheu no cadastro."
		);
		return array( $u, $avisado );
	}

	public static function recusar( $id ) {
		$c = self::exigir_pendente( $id );
		Aut2x_Db::q( 'DELETE FROM a2x_cadastros WHERE id = ?', array( $c->id ) );
		return $c;
	}

	public static function testar_email( $para ) {
		if ( ! Aut2x_Email::configurado() ) {
			throw new Aut2x_Erro( 'email_nao_configurado', 'Preencha "url" e "email" no config.php antes de testar.', 409 );
		}
		try {
			Aut2x_Email::enviar( $para, 'Teste de envio do Aut2x', "Se você recebeu esta mensagem, o envio de e-mail do Aut2x está funcionando.\n\n" . Aut2x_Email::url() );
			self::evento( 'email', null, '' );
		} catch ( RuntimeException $e ) {
			throw new Aut2x_Erro( 'email_falhou', 'O envio falhou. ' . $e->getMessage(), 502 );
		}
	}

	/* ------------------------------------------------------------- captcha */

	private static function assinar( $v ) {
		$s = (string) Aut2x_Db::opcao( 'segredo_cadastro', '' );
		if ( '' === $s ) {
			// INSERT IGNORE + releitura: dois acessos ao mesmo tempo ficam com o mesmo segredo.
			Aut2x_Db::q( "INSERT IGNORE INTO a2x_opcoes (nome, valor) VALUES ('segredo_cadastro', ?)", array( bin2hex( random_bytes( 32 ) ) ) );
			$s = (string) Aut2x_Db::valor( "SELECT valor FROM a2x_opcoes WHERE nome = 'segredo_cadastro'" );
		}
		return hash_hmac( 'sha256', $v, $s );
	}

	/** Soma simples. A resposta não vai para o navegador, só a assinatura dela. */
	private static function novo_captcha() {
		$x    = random_int( 1, 9 );
		$y    = random_int( 1, 9 );
		$base = bin2hex( random_bytes( 16 ) ) . '.' . time();
		return array(
			'token'    => $base . '.' . self::assinar( $base . '.' . ( $x + $y ) ),
			'pergunta' => 'Quanto é ' . self::NUMEROS[ $x ] . ' mais ' . $y . '?',
		);
	}

	private static function conferir_captcha( $d ) {
		$t = isset( $d['captcha_token'] ) && is_string( $d['captcha_token'] ) ? $d['captcha_token'] : '';
		$r = isset( $d['captcha'] ) && is_scalar( $d['captcha'] ) ? trim( (string) $d['captcha'] ) : '';
		if ( ! preg_match( '/^([0-9a-f]{32})\.(\d{10})\.([0-9a-f]{64})$/D', $t, $m ) || ! preg_match( '/^\d{1,2}$/D', $r )
			|| ! hash_equals( self::assinar( $m[1] . '.' . $m[2] . '.' . (int) $r ), $m[3] ) ) {
			if ( isset( $m[1] ) ) {
				self::usar_captcha( $m[1] );
			}
			throw new Aut2x_Erro( 'captcha_incorreto', 'O resultado da soma não confere. Responda a nova pergunta.' );
		}
		$idade = time() - (int) $m[2];
		if ( $idade < self::CAPTCHA_MINIMO || $idade > self::CAPTCHA_VALIDADE || ! self::usar_captcha( $m[1] ) ) {
			throw new Aut2x_Erro( 'captcha_expirado', 'A pergunta expirou. Responda a nova pergunta.' );
		}
	}

	/** Cada pergunta vale uma vez só, certa ou errada. */
	private static function usar_captcha( $chave ) {
		return 1 === Aut2x_Db::q( "INSERT IGNORE INTO a2x_cadastro_eventos (criado_em, tipo, chave) VALUES (?, 'captcha', ?)", array( Aut2x_Core::agora(), $chave ) )->rowCount();
	}

	/* ------------------------------------------------------------- limites */

	/** IPv6: uma conexão recebe um bloco /64 inteiro, então o limite vale para o bloco. */
	private static function rede( $ip ) {
		$b = @inet_pton( $ip );
		return $b && 16 === strlen( $b ) && "\0\0\0\0\0\0\0\0\0\0\xff\xff" !== substr( $b, 0, 12 ) ? inet_ntop( substr( $b, 0, 8 ) . str_repeat( "\0", 8 ) ) : $ip;
	}

	private static function evento( $tipo, $app_id, $ip ) {
		return Aut2x_Db::inserir( 'a2x_cadastro_eventos', array( 'criado_em' => Aut2x_Core::agora(), 'tipo' => $tipo, 'app_id' => $app_id, 'ip' => $ip ) );
	}

	/** $coluna: ip, app_id ou null (geral). */
	private static function contar( $tipo, $segundos, $coluna = null, $valor = null ) {
		$sql = 'SELECT COUNT(*) FROM a2x_cadastro_eventos WHERE tipo = ? AND criado_em >= ?';
		$p   = array( $tipo, Aut2x_Core::antes( $segundos ) );
		if ( $coluna ) {
			$sql .= ' AND ' . $coluna . ' = ?';
			$p[]  = $valor;
		}
		return (int) Aut2x_Db::valor( $sql, $p );
	}

	/** Registra primeiro e conta depois: pedidos simultâneos não furam o limite. */
	private static function reservar( $tipo, $app_id, $ip ) {
		$id  = self::evento( $tipo, $app_id, $ip );
		$msg = '';
		if ( self::contar( $tipo, 3600, 'ip', $ip ) > self::PEDIDOS_IP_HORA ) {
			$msg = 'Já houve vários cadastros a partir da sua conexão. Aguarde uma hora e tente de novo.';
		} elseif ( self::contar( $tipo, 86400, 'app_id', $app_id ) > self::PEDIDOS_APP_DIA ) {
			$msg = 'O limite de cadastros de hoje foi atingido. Tente de novo amanhã.';
		}
		if ( '' !== $msg ) {
			Aut2x_Db::q( 'DELETE FROM a2x_cadastro_eventos WHERE id = ?', array( $id ) );
			throw new Aut2x_Erro( 'limite_cadastros', $msg, 429 );
		}
	}

	/** Envia respeitando o limite diário da caixa. Falha vai para o log de erros do PHP. */
	private static function mandar( $para, $assunto, $texto ) {
		if ( ! Aut2x_Email::configurado() || self::contar( 'email', 86400 ) >= Aut2x_Email::LIMITE_DIA ) {
			return false;
		}
		try {
			Aut2x_Email::enviar( $para, $assunto, $texto . "\n\nMensagem automática do Aut2x." );
			self::evento( 'email', null, '' );
			return true;
		} catch ( RuntimeException $e ) {
			error_log( 'Aut2x: ' . $e->getMessage() );
			return false;
		}
	}

	/** Pedidos sem confirmação e contagens antigas. Chamado na limpeza diária. */
	public static function limpar() {
		Aut2x_Db::q( "DELETE FROM a2x_cadastros WHERE estado = 'email' AND criado_em < ?", array( Aut2x_Core::antes( self::VALIDADE_LINK ) ) );
		Aut2x_Db::q( 'DELETE FROM a2x_cadastro_eventos WHERE criado_em < ?', array( Aut2x_Core::antes( 2 * 86400 ) ) );
	}
}
