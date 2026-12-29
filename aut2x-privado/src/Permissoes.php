<?php
/**
 * Autorização: catálogo de permissões e perfis de cada aplicação, e permissões de cada usuário.
 *
 * O que vale para o usuário são as permissões marcadas nele. O perfil é só um atalho que marca um
 * conjunto de permissões: mudar um perfil depois não altera os usuários já cadastrados.
 */
class Aut2x_Permissoes {

	const MAX_PERMISSOES = 100;
	const MAX_PERFIS     = 20;

	/** Lista genérica com que toda aplicação começa: código => [nome, perfis que a têm]. Editável no painel. */
	const PERFIS_GENERICOS = array( 'A' => 'Administrador', 'G' => 'Gerente', 'E' => 'Editor', 'L' => 'Leitor', 'C' => 'Convidado' );
	const GENERICAS        = array(
		'registros.ver'     => array( 'Ver registros', 'AGELC' ),
		'registros.criar'   => array( 'Criar registros', 'AGE' ),
		'registros.editar'  => array( 'Editar registros', 'AGE' ),
		'registros.excluir' => array( 'Excluir registros', 'AG' ),
		'relatorios.ver'    => array( 'Ver relatórios', 'AGL' ),
		'dados.exportar'    => array( 'Exportar dados', 'AG' ),
		'dados.importar'    => array( 'Importar dados', 'AG' ),
		'financeiro.ver'    => array( 'Ver financeiro', 'AG' ),
		'usuarios.gerir'    => array( 'Gerir usuários', 'AG' ),
		'config.editar'     => array( 'Editar configurações', 'A' ),
	);

	private static $catalogos = array();

	/** A lista genérica no formato de salvar_catalogo(). */
	public static function modelo() {
		$m = array( 'permissoes' => array(), 'perfis' => array() );
		foreach ( self::GENERICAS as $codigo => $g ) {
			$m['permissoes'][] = array( 'codigo' => $codigo, 'nome' => $g[0] );
		}
		foreach ( self::PERFIS_GENERICOS as $letra => $nome ) {
			$codigos = array();
			foreach ( self::GENERICAS as $codigo => $g ) {
				if ( false !== strpos( $g[1], $letra ) ) {
					$codigos[] = $codigo;
				}
			}
			$m['perfis'][] = array( 'nome' => $nome, 'permissoes' => $codigos );
		}
		return $m;
	}

	/** Atualização da v2.0: dá a lista genérica às aplicações que já existiam. Ninguém ganha permissão com isso. */
	public static function semear_apps_antigas() {
		$sql = 'SELECT a.id FROM a2x_apps a WHERE NOT EXISTS (SELECT 1 FROM a2x_permissoes p WHERE p.app_id = a.id)';
		foreach ( Aut2x_Db::todos( $sql ) as $a ) {
			self::salvar_catalogo( $a->id, self::modelo() );
		}
	}

	/** Catálogo da aplicação: permissoes [{id, codigo, nome}] e perfis [{id, nome, permissoes: [codigos]}]. */
	public static function catalogo( $app_id ) {
		$app_id = (int) $app_id;
		if ( isset( self::$catalogos[ $app_id ] ) ) {
			return self::$catalogos[ $app_id ];
		}
		$permissoes = array();
		foreach ( Aut2x_Db::todos( 'SELECT id, codigo, nome FROM a2x_permissoes WHERE app_id = ? ORDER BY ordem, id', array( $app_id ) ) as $p ) {
			$permissoes[] = array( 'id' => (int) $p->id, 'codigo' => $p->codigo, 'nome' => $p->nome );
		}
		$codigos = array();
		$sql     = 'SELECT pp.perfil_id, p.codigo FROM a2x_perfil_permissoes pp JOIN a2x_permissoes p ON p.id = pp.permissao_id WHERE p.app_id = ? ORDER BY p.ordem, p.id';
		foreach ( Aut2x_Db::todos( $sql, array( $app_id ) ) as $l ) {
			$codigos[ (int) $l->perfil_id ][] = $l->codigo;
		}
		$perfis = array();
		foreach ( Aut2x_Db::todos( 'SELECT id, nome FROM a2x_perfis WHERE app_id = ? ORDER BY ordem, id', array( $app_id ) ) as $f ) {
			$id       = (int) $f->id;
			$perfis[] = array( 'id' => $id, 'nome' => $f->nome, 'permissoes' => isset( $codigos[ $id ] ) ? $codigos[ $id ] : array() );
		}
		self::$catalogos[ $app_id ] = array( 'permissoes' => $permissoes, 'perfis' => $perfis );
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

	/** Nome do perfil que tem exatamente estas permissões, ou null (nenhuma permissão, ou combinação personalizada). */
	public static function perfil_de( $app_id, $codigos ) {
		if ( ! $codigos ) {
			return null;
		}
		sort( $codigos );
		$catalogo = self::catalogo( $app_id );
		foreach ( $catalogo['perfis'] as $f ) {
			$do_perfil = $f['permissoes'];
			sort( $do_perfil );
			if ( $do_perfil === $codigos ) {
				return $f['nome'];
			}
		}
		return null;
	}

	/**
	 * Lê "permissoes" (lista de códigos) ou "perfil" (nome) e devolve os ids das permissões.
	 * null = o pedido não fala de permissões, então nada muda. "permissoes" tem precedência.
	 */
	public static function ids_do_pedido( $app_id, $d ) {
		$catalogo = self::catalogo( $app_id );
		if ( array_key_exists( 'permissoes', $d ) ) {
			$codigos = $d['permissoes'];
			if ( ! is_array( $codigos ) ) {
				throw new Aut2x_Erro( 'permissao_invalida', 'Envie "permissoes" como uma lista de códigos.' );
			}
		} elseif ( isset( $d['perfil'] ) && '' !== $d['perfil'] ) {
			$nome    = Aut2x_Core::texto( $d['perfil'], 60 );
			$codigos = null;
			foreach ( $catalogo['perfis'] as $f ) {
				if ( mb_strtolower( $f['nome'], 'UTF-8' ) === mb_strtolower( $nome, 'UTF-8' ) ) {
					$codigos = $f['permissoes'];
				}
			}
			if ( null === $codigos ) {
				throw new Aut2x_Erro( 'perfil_invalido', 'O perfil "' . $nome . '" não existe nesta aplicação.' );
			}
		} else {
			return null;
		}
		$por_codigo = array_column( $catalogo['permissoes'], 'id', 'codigo' );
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

	/* ------------------------------------------------------ salvar catálogo */

	private static function lista( $d, $campo, $max ) {
		if ( ! isset( $d[ $campo ] ) || ! is_array( $d[ $campo ] ) ) {
			throw new Aut2x_Erro( 'catalogo_invalido', 'Envie "permissoes" e "perfis" como listas.' );
		}
		if ( count( $d[ $campo ] ) > $max ) {
			throw new Aut2x_Erro( 'catalogo_invalido', 'São no máximo ' . self::MAX_PERMISSOES . ' permissões e ' . self::MAX_PERFIS . ' perfis por aplicação.' );
		}
		foreach ( $d[ $campo ] as $item ) {
			if ( ! is_array( $item ) ) {
				throw new Aut2x_Erro( 'catalogo_invalido', 'Item inválido na lista "' . $campo . '".' );
			}
		}
		return array_values( $d[ $campo ] );
	}

	/**
	 * Substitui o catálogo inteiro da aplicação. Itens com "id" são alterados (renomear um código
	 * mantém a permissão nos usuários); sem "id", casam pelo código. O que ficar de fora é excluído,
	 * inclusive dos usuários e perfis que o tinham.
	 */
	public static function salvar_catalogo( $app_id, $d ) {
		$app_id     = (int) $app_id;
		$permissoes = array();
		foreach ( self::lista( $d, 'permissoes', self::MAX_PERMISSOES ) as $p ) {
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
		$perfis = array();
		foreach ( self::lista( $d, 'perfis', self::MAX_PERFIS ) as $f ) {
			$nome = Aut2x_Core::texto( isset( $f['nome'] ) ? $f['nome'] : '', 60 );
			if ( '' === $nome ) {
				throw new Aut2x_Erro( 'perfil_invalido', 'Informe o nome de todos os perfis.' );
			}
			$chave = mb_strtolower( $nome, 'UTF-8' );
			if ( isset( $perfis[ $chave ] ) ) {
				throw new Aut2x_Erro( 'perfil_repetido', 'O perfil "' . $nome . '" está repetido.' );
			}
			$codigos = isset( $f['permissoes'] ) && is_array( $f['permissoes'] ) ? $f['permissoes'] : array();
			foreach ( $codigos as $c ) {
				if ( ! is_string( $c ) || ! isset( $permissoes[ $c ] ) ) {
					throw new Aut2x_Erro( 'permissao_invalida', 'O perfil "' . $nome . '" usa uma permissão que não está na lista.' );
				}
			}
			$perfis[ $chave ] = array( 'nome' => $nome, 'permissoes' => array_unique( $codigos ) );
		}

		Aut2x_Db::transacao(
			function () use ( $app_id, $permissoes, $perfis ) {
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
						$ids[ $codigo ] = Aut2x_Db::inserir( 'a2x_permissoes', array( 'app_id' => $app_id ) + $linha );
					}
				}
				// Nada aponta para o id do perfil (é só um atalho), então basta regravar.
				Aut2x_Db::q( 'DELETE FROM a2x_perfis WHERE app_id = ?', array( $app_id ) );
				$ordem = 0;
				foreach ( $perfis as $f ) {
					$perfil_id = Aut2x_Db::inserir( 'a2x_perfis', array( 'app_id' => $app_id, 'nome' => $f['nome'], 'ordem' => $ordem++ ) );
					foreach ( $f['permissoes'] as $c ) {
						Aut2x_Db::q( 'INSERT INTO a2x_perfil_permissoes (perfil_id, permissao_id) VALUES (?, ?)', array( $perfil_id, $ids[ $c ] ) );
					}
				}
			}
		);
		unset( self::$catalogos[ $app_id ] );
		return self::catalogo( $app_id );
	}
}
