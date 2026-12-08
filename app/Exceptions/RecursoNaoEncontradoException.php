<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Recurso inexistente ou que nao pertence ao usuario autenticado (HTTP 404).
 * Violacoes de regra de negocio usam DomainException (HTTP 422).
 */
class RecursoNaoEncontradoException extends RuntimeException {}
