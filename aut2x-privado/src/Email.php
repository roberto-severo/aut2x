<?php
/** Envio de e-mail de texto por SMTP autenticado, sem dependências. Configuração em config.php ('email'). */
class Aut2x_Email {

	const LIMITE_DIA = 90; // a caixa gratuita do Hostinger envia até 100 por dia

	private static function conf() {
		$c = aut2x_config( 'email', array() );
		return array_merge(
			array( 'host' => '', 'porta' => 465, 'seguranca' => 'ssl', 'usuario' => '', 'senha' => '', 'nome' => 'Aut2x', 'avisar' => '' ),
			is_array( $c ) ? $c : array()
		);
	}

	public static function configurado() {
		$c = self::conf();
		return '' !== $c['host'] && '' !== $c['usuario'] && '' !== $c['senha'] && '' !== self::url();
	}

	/** Endereço público do Aut2x. Vem só do config.php: nunca do cabeçalho Host, que o visitante controla. */
	public static function url() {
		return rtrim( (string) aut2x_config( 'url', '' ), '/' );
	}

	public static function avisar() {
		return (string) self::conf()['avisar'];
	}

	/** Para o painel. Nunca inclui a senha. */
	public static function situacao() {
		$c = self::conf();
		return array( 'configurado' => self::configurado(), 'remetente' => $c['usuario'], 'avisar' => $c['avisar'], 'limite_dia' => self::LIMITE_DIA );
	}

	/** @throws RuntimeException se o servidor recusar */
	public static function enviar( $para, $assunto, $texto ) {
		if ( ! self::configurado() ) {
			throw new RuntimeException( 'Envio de e-mail não configurado.' );
		}
		$c      = self::conf();
		$remoto = ( 'ssl' === $c['seguranca'] ? 'ssl://' : 'tcp://' ) . $c['host'] . ':' . (int) $c['porta'];
		$s      = @stream_socket_client( $remoto, $n, $erro, 10 );
		if ( ! $s ) {
			throw new RuntimeException( 'SMTP: sem conexão com ' . $c['host'] . ' (' . $erro . ')' );
		}
		stream_set_timeout( $s, 15 );
		try {
			$nome_local = parse_url( self::url(), PHP_URL_HOST );
			$nome_local = $nome_local ? $nome_local : 'localhost';
			self::cmd( $s, null, 220 );
			self::cmd( $s, 'EHLO ' . $nome_local, 250 );
			if ( 'tls' === $c['seguranca'] ) {
				self::cmd( $s, 'STARTTLS', 220 );
				if ( ! @stream_socket_enable_crypto( $s, true, STREAM_CRYPTO_METHOD_TLS_CLIENT ) ) {
					throw new RuntimeException( 'SMTP: falha ao iniciar a conexão segura.' );
				}
				self::cmd( $s, 'EHLO ' . $nome_local, 250 );
			}
			self::cmd( $s, 'AUTH LOGIN', 334 );
			self::cmd( $s, base64_encode( $c['usuario'] ), 334 );
			self::cmd( $s, base64_encode( $c['senha'] ), 235 );
			self::cmd( $s, 'MAIL FROM:<' . $c['usuario'] . '>', 250 );
			self::cmd( $s, 'RCPT TO:<' . $para . '>', 250 );
			self::cmd( $s, 'DATA', 354 );
			$cab = array(
				'Date: ' . date( 'r' ),
				'From: ' . self::codificar( $c['nome'] ) . ' <' . $c['usuario'] . '>',
				'To: <' . $para . '>',
				'Subject: ' . self::codificar( $assunto ),
				'Message-ID: <' . bin2hex( random_bytes( 16 ) ) . '@' . $nome_local . '>',
				'Auto-Submitted: auto-generated',
				'MIME-Version: 1.0',
				'Content-Type: text/plain; charset=utf-8',
				'Content-Transfer-Encoding: base64',
			);
			self::cmd( $s, implode( "\r\n", $cab ) . "\r\n\r\n" . chunk_split( base64_encode( $texto ), 76, "\r\n" ) . '.', 250 );
			@fwrite( $s, "QUIT\r\n" );
		} finally {
			fclose( $s );
		}
	}

	private static function codificar( $v ) {
		$partes = array();
		foreach ( self::pedacos( preg_replace( '/[\r\n]+/', ' ', (string) $v ) ) as $p ) {
			$partes[] = '=?UTF-8?B?' . base64_encode( $p ) . '?=';
		}
		return implode( "\r\n ", $partes );
	}

	/** Pedaços de 10 caracteres: cada palavra codificada cabe no limite de 75 bytes. */
	private static function pedacos( $v ) {
		$r = array();
		for ( $i = 0, $n = mb_strlen( $v, 'UTF-8' ); $i < $n; $i += 10 ) {
			$r[] = mb_substr( $v, $i, 10, 'UTF-8' );
		}
		return $r;
	}

	private static function cmd( $s, $linha, $esperado ) {
		if ( null !== $linha ) {
			fwrite( $s, $linha . "\r\n" );
		}
		do {
			$r = fgets( $s, 1024 );
			if ( false === $r ) {
				throw new RuntimeException( 'SMTP: o servidor não respondeu.' );
			}
		} while ( isset( $r[3] ) && '-' === $r[3] );
		if ( (int) substr( $r, 0, 3 ) !== $esperado ) {
			throw new RuntimeException( 'SMTP: ' . trim( $r ) );
		}
	}
}
