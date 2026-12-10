<?php

namespace Luinuxscl\LnxOAuth\Http;

use RuntimeException;

/**
 * Excepción lanzada al solicitar una conexión OAuth no configurada.
 */
class OAuthConnectionMissing extends RuntimeException {}
