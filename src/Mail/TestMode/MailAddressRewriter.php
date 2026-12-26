<?php

namespace Mail\TestMode;

use Pes\Mail\Assembly;
use Pes\Mail\Assembly\Content;
use Pes\Mail\Assembly\Party;
use Pes\Mail\AssemblyInterface;

/**
 * Přepis Party a Content pro režim B nebo C. Původní Party ani Content nemění.
 */
final class MailAddressRewriter {

    public function __construct(private readonly MailTestConfig $config) {
    }

    /**
     * @return array{assembly: AssemblyInterface, original: array<string, mixed>}
     */
    public function rewrite(?AssemblyInterface $assembly): array {
        $this->config->assertRewriteReady();
        if ($assembly === null || $assembly->getParty() === null || $assembly->getContent() === null) {
            throw new MailTestException('Testovací přepis vyžaduje Party i Content.');
        }
        $originalParty = $assembly->getParty();
        $originalContent = $assembly->getContent();
        $snapshot = MailPartySnapshot::fromPartyAndContent($originalParty, $originalContent);

        $newParty = $this->copyFrom($originalParty);
        if ($this->config->mode() === MailTestConfig::MODE_REWRITE_C) {
            $newParty->addTo($this->config->fixedTo(), 'testovací schránka');
        } else {
            $used = [];
            foreach ($originalParty->getToArray() as [$address, $name]) {
                $newParty->addTo($this->mapAddress((string) $address, $used), (string) $name);
            }
            foreach ($originalParty->getCcArray() as [$address, $name]) {
                $newParty->addCc($this->mapAddress((string) $address, $used), (string) $name);
            }
            foreach ($originalParty->getBccArray() as [$address, $name]) {
                $newParty->addBcc($this->mapAddress((string) $address, $used), (string) $name);
            }
        }

        $this->applyReplyTo($originalParty, $newParty);

        $banner = $this->bannerHtml($snapshot);
        $subject = $this->subjectPrefix($snapshot) . $originalContent->getSubjectRaw();
        $newContent = (new Content())
            ->setSubject($subject)
            ->setHtml($banner . $originalContent->getHtml())
            ->setAttachments($originalContent->getAttachments());

        $rewritten = (new Assembly())
            ->setParty($newParty)
            ->setContent($newContent);

        return ['assembly' => $rewritten, 'original' => $snapshot];
    }

    public function mapAddress(string $address, array &$usedLocalParts = []): string {
        $parsed = $this->parse($address);
        $combined = $parsed['local'] . '.at.' . $parsed['domain'];
        $encoded = $this->encodeLocalPart($combined);
        if (strlen($encoded) > 63) {
            $fingerprint = substr(hash('sha256', strtolower($address)), 0, 8);
            $encoded = substr($encoded, 0, 54) . '.' . $fingerprint;
        }
        $key = strtolower($encoded);
        if (isset($usedLocalParts[$key]) && $usedLocalParts[$key] !== strtolower($address)) {
            $fingerprint = substr(hash('sha256', strtolower($address)), 0, 8);
            $encoded = substr($encoded, 0, 54) . '.' . $fingerprint;
            $key = strtolower($encoded);
        }
        $usedLocalParts[$key] = strtolower($address);
        return $encoded . '@' . $this->config->rewriteDomain();
    }

    private function applyReplyTo(Party $original, Party $target): void {
        $replyTo = $original->getReplyToArray();
        if ($replyTo === []) {
            return;
        }
        if ($this->config->replyToPolicy() === MailTestConfig::REPLY_TO_CLEAR) {
            return;
        }
        if ($this->config->mode() === MailTestConfig::MODE_REWRITE_C) {
            $target->addReplyTo($this->config->fixedTo(), 'testovací schránka');
            return;
        }
        $used = [];
        foreach ($replyTo as [$address, $name]) {
            $target->addReplyTo($this->mapAddress((string) $address, $used), (string) $name);
        }
    }

    private function copyFrom(Party $original): Party {
        $from = $original->getFromArray();
        $party = new Party();
        if ($from !== []) {
            $party->setFrom((string) ($from[0] ?? ''), (string) ($from[1] ?? ''));
        }
        return $party;
    }

    /** @param array<string, mixed> $snapshot */
    private function subjectPrefix(array $snapshot): string {
        $tos = array_column($snapshot['to'], 0);
        if ($tos === []) {
            $tos = array_merge(array_column($snapshot['cc'], 0), array_column($snapshot['bcc'], 0));
        }
        $listed = $tos === [] ? 'bez příjemce' : implode(', ', $tos);
        return '[TEST pro ' . $listed . '] ';
    }

    /** @param array<string, mixed> $snapshot */
    private function bannerHtml(array $snapshot): string {
        $e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $fmt = static function (array $pairs) use ($e): string {
            if ($pairs === []) {
                return '—';
            }
            $parts = [];
            foreach ($pairs as $pair) {
                $parts[] = $e((string) $pair[0]) . ($pair[1] !== '' && $pair[1] !== null ? ' (' . $e((string) $pair[1]) . ')' : '');
            }
            return implode(', ', $parts);
        };
        return '<div style="background:#fff3cd;border:1px solid #856404;padding:12px;margin:0 0 16px;font-family:sans-serif;">'
            . '<strong>TESTOVACÍ REŽIM:</strong> zpráva nešla příjemci z databáze.'
            . '<br>Původní To: ' . $fmt($snapshot['to'])
            . '<br>Původní CC: ' . $fmt($snapshot['cc'])
            . '<br>Původní BCC: ' . $fmt($snapshot['bcc'])
            . '<br>Původní Reply-To: ' . $fmt($snapshot['replyTo'])
            . '</div>';
    }

    /** @return array{local: string, domain: string} */
    private function parse(string $address): array {
        $address = trim($address);
        $at = strrpos($address, '@');
        if ($at === false || $at === 0 || $at === strlen($address) - 1) {
            throw new MailTestException("Adresu nelze přepsat: '$address'.");
        }
        return [
            'local' => substr($address, 0, $at),
            'domain' => substr($address, $at + 1),
        ];
    }

    private function encodeLocalPart(string $local): string {
        $out = '';
        $len = strlen($local);
        for ($i = 0; $i < $len; $i++) {
            $ch = $local[$i];
            if (preg_match('/[A-Za-z0-9._+-]/', $ch) === 1) {
                $out .= $ch;
            } else {
                $out .= '_' . bin2hex($ch);
            }
        }
        $out = trim($out, '.');
        return $out === '' ? 'x' : $out;
    }
}
