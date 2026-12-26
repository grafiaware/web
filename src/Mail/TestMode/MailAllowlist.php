<?php

namespace Mail\TestMode;

use Pes\Mail\Assembly\Party;

/**
 * Po přepisu pustí ven jen adresy z allowlistu: To, CC, BCC i Reply-To.
 */
final class MailAllowlist {

    public function __construct(private readonly MailTestConfig $config) {
    }

    /**
     * @return list<string> adresy mimo allowlist (prázdné = vše v pořádku)
     */
    public function rejectedAddresses(Party $party): array {
        $rejected = [];
        foreach (['to' => $party->getToArray(), 'cc' => $party->getCcArray(), 'bcc' => $party->getBccArray(), 'replyTo' => $party->getReplyToArray()] as $pairs) {
            foreach ($pairs as $pair) {
                $address = strtolower(trim((string) ($pair[0] ?? '')));
                if ($address === '' || !$this->isAllowed($address)) {
                    $rejected[] = $address === '' ? '(prázdná adresa)' : $address;
                }
            }
        }
        return array_values(array_unique($rejected));
    }

    public function isAllowed(string $address): bool {
        $address = strtolower(trim($address));
        $explicit = $this->config->allowlist();
        if ($explicit !== []) {
            if (in_array($address, $explicit, true)) {
                return true;
            }
            return $this->config->mode() === MailTestConfig::MODE_REWRITE_C && $address === $this->config->fixedTo();
        }
        if ($this->config->mode() === MailTestConfig::MODE_REWRITE_C) {
            return $address === $this->config->fixedTo();
        }
        if ($this->config->mode() === MailTestConfig::MODE_REWRITE_B) {
            $suffix = '@' . $this->config->rewriteDomain();
            return $this->config->rewriteDomain() !== '' && str_ends_with($address, $suffix);
        }
        return false;
    }
}
