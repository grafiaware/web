<?php

namespace Mail\TestMode;

use Pes\Mail\Exception\MailExceptionInterface;
use RuntimeException;

/**
 * Selhání testovacího režimu pošty (zápis zachycení, allowlist, neplatná konfigurace).
 * Implementuje MailExceptionInterface, aby stávající mailery a kontroléry selhání zachytily stejně jako chybu SMTP.
 */
final class MailTestException extends RuntimeException implements MailExceptionInterface {
}
