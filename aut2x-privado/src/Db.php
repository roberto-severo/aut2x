<?php
/** Acesso ao MySQL/MariaDB via PDO, sempre com consultas preparadas. */
class Aut2x_Db {
	/** Versão do schema.sql. Ao mudar o banco, aumente aqui e no INSERT do schema.sql. */
	const SCHEMA = 4;

	private static $pdo;

	public static function pdo() {
		if ( ! self::$pdo ) {
			$c   = aut2x_config( 'db' );
			$dsn = 'mysql:host=' . $c['host'] . ';port=' . ( isset( $c['porta'] ) ? (int) $c['porta'] : 3306 ) . ';dbname=' . $c['nome'] . ';charset=utf8mb4';
			self::$pdo = new PDO(
				$dsn,
				$c['usuario'],
				$c['senha'],
				array(
					PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
					PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ,
					PDO::ATTR_EMULATE_PREPARES   => false,
				)
			);
			self::$pdo->exec( "SET time_zone = '+00:00'" );
		}
		return self::$pdo;
	}

	public static function q( $sql, $params = array() ) {
		$st = self::pdo()->prepare( $sql );
		$st->execute( array_values( $params ) );
		return $st;
	}

	public static function um( $sql, $params = array() ) {
		$r = self::q( $sql, $params )->fetch();
		return $r ? $r : null;
	}

	public static function todos( $sql, $params = array() ) {
		return self::q( $sql, $params )->fetchAll();
	}

	public static function valor( $sql, $params = array() ) {
		$v = self::q( $sql, $params )->fetchColumn();
		return false === $v ? null : $v;
	}

	public static function inserir( $tabela, $dados ) {
		$cols = array_keys( $dados );
		$sql  = 'INSERT INTO ' . $tabela . ' (' . implode( ',', $cols ) . ') VALUES (' . implode( ',', array_fill( 0, count( $cols ), '?' ) ) . ')';
		self::q( $sql, array_values( $dados ) );
		return (int) self::pdo()->lastInsertId();
	}

	public static function atualizar( $tabela, $dados, $id ) {
		$sets = array();
		foreach ( array_keys( $dados ) as $c ) {
			$sets[] = $c . ' = ?';
		}
		$params   = array_values( $dados );
		$params[] = (int) $id;
		return self::q( 'UPDATE ' . $tabela . ' SET ' . implode( ', ', $sets ) . ' WHERE id = ?', $params )->rowCount();
	}

	/** Cria as tabelas a partir do schema.sql (usado quando o banco ainda está vazio). */
	public static function instalar_schema() {
		$sql = (string) file_get_contents( AUT2X_PRIVADO . '/schema.sql' );
		$sql = preg_replace( '/(^|\s)--\s.*$/m', '', $sql );
		foreach ( preg_split( '/;\s*$/m', $sql ) as $cmd ) {
			if ( '' !== trim( $cmd ) ) {
				self::pdo()->exec( $cmd );
			}
		}
		self::$opcoes = null;
	}

	/**
	 * Banco de uma versão anterior: cria as tabelas e colunas novas sem mexer nos dados.
	 * O schema.sql só tem CREATE TABLE IF NOT EXISTS e INSERT IGNORE, então repetir não apaga nada.
	 */
	public static function migrar() {
		if ( (int) self::opcao( 'versao_schema', 0 ) < self::SCHEMA ) {
			self::instalar_schema();
			self::colunas_novas();
			self::salvar_opcao( 'versao_schema', self::SCHEMA );
		}
	}

	/** Colunas acrescentadas a tabelas que já existiam (o CREATE TABLE IF NOT EXISTS não as cria). */
	private static function colunas_novas() {
		$novas = array(
			// v3: cadastro pelo próprio usuário
			'ALTER TABLE a2x_apps ADD COLUMN cadastro_aberto TINYINT(1) NOT NULL DEFAULT 0',
			'ALTER TABLE a2x_apps ADD COLUMN cadastro_aprovacao TINYINT(1) NOT NULL DEFAULT 1',
			'ALTER TABLE a2x_apps ADD COLUMN cadastro_confirma TINYINT(1) NOT NULL DEFAULT 0',
			'ALTER TABLE a2x_usuarios ADD COLUMN email VARCHAR(190) NULL DEFAULT NULL',
			'ALTER TABLE a2x_usuarios ADD COLUMN email_chave VARCHAR(190) NULL DEFAULT NULL',
			'ALTER TABLE a2x_usuarios ADD COLUMN celular VARCHAR(20) NULL DEFAULT NULL',
			'ALTER TABLE a2x_usuarios ADD COLUMN consentimento_em DATETIME NULL DEFAULT NULL',
			'ALTER TABLE a2x_usuarios ADD UNIQUE KEY uk_app_email (app_id, email_chave)',
			'ALTER TABLE a2x_permissoes ADD COLUMN inicial TINYINT(1) NOT NULL DEFAULT 0',
			// v4: e-mail na resposta do login
			'ALTER TABLE a2x_apps ADD COLUMN login_email TINYINT(1) NOT NULL DEFAULT 0',
		);
		foreach ( $novas as $sql ) {
			try {
				self::pdo()->exec( $sql );
			} catch ( PDOException $e ) {
				// 1060 = coluna já existe, 1061 = índice já existe.
				if ( ! isset( $e->errorInfo[1] ) || ! in_array( (int) $e->errorInfo[1], array( 1060, 1061 ), true ) ) {
					throw $e;
				}
			}
		}
	}

	/** Executa tudo ou nada. Aceita chamadas aninhadas (vale a transação de fora). */
	public static function transacao( $funcao ) {
		if ( self::pdo()->inTransaction() ) {
			return $funcao();
		}
		self::pdo()->beginTransaction();
		try {
			$r = $funcao();
			self::pdo()->commit();
			return $r;
		} catch ( Throwable $e ) {
			if ( self::pdo()->inTransaction() ) {
				self::pdo()->rollBack();
			}
			throw $e;
		}
	}

	/* opções (tabela a2x_opcoes) */

	private static $opcoes;

	public static function opcao( $nome, $padrao = null ) {
		if ( null === self::$opcoes ) {
			self::$opcoes = array();
			foreach ( self::todos( 'SELECT nome, valor FROM a2x_opcoes' ) as $o ) {
				self::$opcoes[ $o->nome ] = $o->valor;
			}
		}
		return array_key_exists( $nome, self::$opcoes ) ? self::$opcoes[ $nome ] : $padrao;
	}

	public static function salvar_opcao( $nome, $valor ) {
		self::q( 'INSERT INTO a2x_opcoes (nome, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)', array( $nome, (string) $valor ) );
		if ( null !== self::$opcoes ) {
			self::$opcoes[ $nome ] = (string) $valor;
		}
	}

	public static function apagar_opcao( $nome ) {
		self::q( 'DELETE FROM a2x_opcoes WHERE nome = ?', array( $nome ) );
		if ( null !== self::$opcoes ) {
			unset( self::$opcoes[ $nome ] );
		}
	}
}
