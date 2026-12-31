<?php
/**
 * Autorização: catálogo de permissões de cada aplicação e o que está marcado em cada usuário.
 * Aplicação sem catálogo não usa autorização: o login dela responde sem o campo "permissoes".
 * O Aut2x só guarda e devolve os códigos; o que cada um libera é decisão da aplicação.
 */
class Aut2x_Permissoes {

	const MAX_PERMISSOES = 100;

	/** Lista genérica com que toda aplicação nova começa: código => nome. Editável no painel. */
	const GENERICAS = array(
		'registros.ver'     => 'Ver registros',
		'registros.criar'   => 'Criar registros',
		'registros.editar'  => 'Editar registros',
		'registros.excluir' => 'Excluir registros',
		'relatorios.ver'    => 'Ver relatórios',
		'dados.exportar'    => 'Exportar dados',
		'dados.importar'    => 'Importar dados',
		'financeiro.ver'    => 'Ver financeiro',
		'usuarios.gerir'    => 'Gerir usuários',
		'config.editar'     => 'Editar configurações',
	);

	private static $catalogos = array();

	/** A lista genérica no formato de salvar_catalogo(). */
	public static function modelo() {
		$lista = array();
		foreach ( self::GENERICAS as $codigo => $nome ) {
			$lista[] = array( 'codigo' => $codigo, 'nome' => $nome );
		}
		return $lista;
	}

	/** Permissões que existem na aplicação: [{id, codigo, nome, inicial}]. */
	public static function catalogo( $app_id ) {
		$app_id = (int) $app_id;
		if ( isset( self::$catalogos[ $app_id ] ) ) {
			return self::$catalogos[ $app_id ];
		}
		$permissoes = array();
		foreach ( Aut2x_Db::todos( 'SELECT id, codigo, nome, inicial FROM a2x_permissoes WHERE app_id = ? ORDER BY ordem, id', array( $app_id ) ) as $p ) {
			$permissoes[] = array( 'id' => (int) $p->id, 'codigo' => $p->codigo, 'nome' => $p->nome, 'inicial' => (bool) $p->inicial );
		}
		self::$catalogos[ $app_id ] = $permissoes;
		return self::$catalogos[ $app_id ];
	}

	/** Códigos das permissões de vários usuários, na ordem do catálogo: [usuario_id => [codigos]]. */
	public static function de_usuarios( $ids ) {
		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		$r   = array_fill_keys( $ids, array() );
		if ( $ids ) {
			$sql = 'SELECT up.usuario_id, p.codigo FROM a2x_usuario_permissoes up JOIN a2x_permissoes p ON p.id = up.permissao_id
			 WHERE up.usuario_id IN (' . implode( ',', array_fill( 0, count( $ids ), '?' ) ) . ') ORDER BY p.ordem, p.id';
			foreach ( Aut2x_Db::todos( $sql, $ids ) as $l ) {
				$r[ (int) $l->usuario_id ][] = $l->codigo;
			}
		}
		return $r;
	}

	public static function de_usuario( $id ) {
		$r = self::de_usuarios( array( $id ) );
		return $r[ (int) $id ];
	}

	/** Lê "permissoes" (lista de códigos) e devolve os ids. null = o pedido não fala de permissões, então nada muda. */
	public static function ids_do_pedido( $app_id, $d ) {
		if ( ! array_key_exists( 'permissoes', $d ) ) {
			return null;
		}
		$codigos = $d['permissoes'];
		if ( ! is_array( $codigos ) ) {
			throw new Aut2x_Erro( 'permissao_invalida', 'Envie "permissoes" como uma lista de códigos.' );
		}
		$por_codigo = array_column( self::catalogo( $app_id ), 'id', 'codigo' );
		$ids        = array();
		foreach ( $codigos as $c ) {
			if ( ! is_string( $c ) || ! isset( $por_codigo[ $c ] ) ) {
				throw new Aut2x_Erro( 'permissao_invalida', 'A permissão "' . Aut2x_Core::texto( $c, 60 ) . '" não existe nesta aplicação.' );
			}
			$ids[ $por_codigo[ $c ] ] = true;
		}
		return array_keys( $ids );
	}

	/** Troca todas as permissões do usuário. Chame dentro de uma transação. */
	public static function gravar_do_usuario( $usuario_id, $ids ) {
		Aut2x_Db::q( 'DELETE FROM a2x_usuario_permissoes WHERE usuario_id = ?', array( (int) $usuario_id ) );
		foreach ( $ids as $id ) {
			Aut2x_Db::q( 'INSERT INTO a2x_usuario_permissoes (usuario_id, permissao_id) VALUES (?, ?)', array( (int) $usuario_id, (int) $id ) );
		}
	}

	/** Define quais permissões já vêm marcadas em quem se cadastra sozinho. */
	public static function gravar_iniciais( $app_id, $ids ) {
		Aut2x_Db::q( 'UPDATE a2x_permissoes SET inicial = 0 WHERE app_id = ?', array( (int) $app_id ) );
		foreach ( $ids as $id ) {
			Aut2x_Db::q( 'UPDATE a2x_permissoes SET inicial = 1 WHERE id = ? AND app_id = ?', array( (int) $id, (int) $app_id ) );
		}
		unset( self::$catalogos[ (int) $app_id ] );
	}

	/* ------------------------------------------------------ salvar catálogo */

	/**
	 * Substitui o catálogo inteiro da aplicação. Itens com "id" são alterados (renomear um código
	 * mantém a permissão nos usuários); sem "id", casam pelo código. O que ficar de fora é excluído,
	 * inclusive dos usuários que o tinham.
	 */
	public static function salvar_catalogo( $app_id, $d ) {
		$app_id     = (int) $app_id;
		$permissoes = array();
		if ( ! isset( $d['permissoes'] ) || ! is_array( $d['permissoes'] ) ) {
			throw new Aut2x_Erro( 'catalogo_invalido', 'Envie "permissoes" como uma lista.' );
		}
		if ( count( $d['permissoes'] ) > self::MAX_PERMISSOES ) {
			throw new Aut2x_Erro( 'catalogo_invalido', 'São no máximo ' . self::MAX_PERMISSOES . ' permissões por aplicação.' );
		}
		foreach ( $d['permissoes'] as $p ) {
			if ( ! is_array( $p ) ) {
				throw new Aut2x_Erro( 'catalogo_invalido', 'Item inválido na lista "permissoes".' );
			}
			$codigo = isset( $p['codigo'] ) && is_scalar( $p['codigo'] ) ? strtolower( trim( (string) $p['codigo'] ) ) : '';
			if ( strlen( $codigo ) > 60 || ! preg_match( '/^[a-z0-9][a-z0-9_-]*(\.[a-z0-9_-]+)*$/D', $codigo ) ) {
				throw new Aut2x_Erro( 'codigo_invalido', 'Código de permissão inválido: "' . Aut2x_Core::texto( $codigo, 60 ) . '". Use o formato recurso.acao, com letras minúsculas sem acento, números, _ ou -, até 60 caracteres.' );
			}
			if ( isset( $permissoes[ $codigo ] ) ) {
				throw new Aut2x_Erro( 'codigo_repetido', 'O código "' . $codigo . '" está repetido.' );
			}
			$permissoes[ $codigo ] = array(
				'id'   => isset( $p['id'] ) ? (int) $p['id'] : 0,
				'nome' => Aut2x_Core::texto( isset( $p['nome'] ) ? $p['nome'] : '', 100 ),
			);
		}

		Aut2x_Db::transacao(
			function () use ( $app_id, $permissoes ) {
				// Trava a aplicação: dois salvamentos ao mesmo tempo não se misturam.
				Aut2x_Db::q( 'SELECT id FROM a2x_apps WHERE id = ? FOR UPDATE', array( $app_id ) );
				$atuais = array(); // id => código
				foreach ( Aut2x_Db::todos( 'SELECT id, codigo FROM a2x_permissoes WHERE app_id = ?', array( $app_id ) ) as $p ) {
					$atuais[ (int) $p->id ] = $p->codigo;
				}
				$ids   = array(); // código => id existente
				$usado = array();
				foreach ( $permissoes as $codigo => $p ) {
					if ( $p['id'] && isset( $atuais[ $p['id'] ] ) && ! isset( $usado[ $p['id'] ] ) ) {
						$ids[ $codigo ]    = $p['id'];
						$usado[ $p['id'] ] = true;
					}
				}
				foreach ( $permissoes as $codigo => $p ) {
					$id = array_search( (string) $codigo, $atuais, true );
					if ( ! isset( $ids[ $codigo ] ) && false !== $id && ! isset( $usado[ $id ] ) ) {
						$ids[ $codigo ] = $id;
						$usado[ $id ]   = true;
					}
				}
				foreach ( array_diff( array_keys( $atuais ), array_keys( $usado ) ) as $id ) {
					Aut2x_Db::q( 'DELETE FROM a2x_permissoes WHERE id = ?', array( $id ) );
				}
				// Código provisório antes de renomear, para permitir trocar dois códigos entre si.
				foreach ( $ids as $codigo => $id ) {
					if ( $atuais[ $id ] !== (string) $codigo ) {
						Aut2x_Db::atualizar( 'a2x_permissoes', array( 'codigo' => '~' . $id ), $id );
					}
				}
				$ordem = 0;
				foreach ( $permissoes as $codigo => $p ) {
					$linha = array( 'codigo' => (string) $codigo, 'nome' => $p['nome'], 'ordem' => $ordem++ );
					if ( isset( $ids[ $codigo ] ) ) {
						Aut2x_Db::atualizar( 'a2x_permissoes', $linha, $ids[ $codigo ] );
					} else {
						Aut2x_Db::inserir( 'a2x_permissoes', array( 'app_id' => $app_id ) + $linha );
					}
				}
			}
		);
		unset( self::$catalogos[ $app_id ] );
		return self::catalogo( $app_id );
	}
}
