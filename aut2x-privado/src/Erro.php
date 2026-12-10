<?php
/** Erro de negócio com status HTTP e código legível por máquina. */
class Aut2x_Erro extends Exception {
	public $codigo;
	public $status;

	public function __construct( $codigo, $mensagem, $status = 400 ) {
		parent::__construct( $mensagem );
		$this->codigo = $codigo;
		$this->status = $status;
	}
}
