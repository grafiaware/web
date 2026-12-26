<?php

namespace Mail\TestMode;

use Pes\Mail\AssemblyInterface;
use Pes\Mail\Mail;
use Pes\Mail\MailInterface;

/**
 * Jeden háček pro všechny odesílatele, kteří berou MailInterface z kontejneru.
 * SMTP parametry nevaliduje. Při vypnutém příznaku předá Assembly beze změny a allowlist nespouští.
 */
final class MailTestDecorator implements MailInterface {

    public function __construct(
        private readonly MailInterface $inner,
        private readonly MailTestConfig $config,
        private readonly MailCaptureStore $store,
    ) {
    }

    public function mail(?AssemblyInterface $assembly = null): bool {
        if (!$this->config->isEnabled()) {
            return $this->inner->mail($assembly);
        }

        $snapshot = MailPartySnapshot::fromAssembly($assembly);

        if ($this->config->isCapture() || $this->config->mode() === MailTestConfig::MODE_CAPTURE) {
            $this->store->save($snapshot, ['mode' => MailTestConfig::MODE_CAPTURE, 'status' => 'captured']);
            return true;
        }

        $this->config->assertRewriteReady();
        try {
            $rewritten = (new MailAddressRewriter($this->config))->rewrite($assembly);
        } catch (MailTestException $e) {
            $this->store->save($snapshot, [
                'mode' => $this->config->mode(),
                'status' => 'refused',
                'refuseReason' => $e->getMessage(),
            ]);
            throw $e;
        }

        $party = $rewritten['assembly']->getParty();
        $rejected = (new MailAllowlist($this->config))->rejectedAddresses($party);
        if ($rejected !== []) {
            $reason = 'Allowlist odmítl adresy: ' . implode(', ', $rejected);
            $this->store->save($snapshot, [
                'mode' => $this->config->mode(),
                'status' => 'refused',
                'refuseReason' => $reason,
            ]);
            throw new MailTestException($reason . '. Zpráva se neodeslala, je v zachycení.');
        }

        return $this->inner->mail($rewritten['assembly']);
    }

    public static function actionOnSend(
        bool $result,
        array $to,
        array $cc,
        array $bcc,
        string $subject,
        string $body,
        string $from,
        array $extra
    ): void {
        Mail::actionOnSend($result, $to, $cc, $bcc, $subject, $body, $from, $extra);
    }
}
