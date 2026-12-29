<?php
namespace Sendmail\Middleware\Sendmail\Campaign;

use Sendmail\Middleware\Sendmail\Campaign\CampaignProviderInterface;
use Sendmail\Middleware\Sendmail\Campaign\AssemblyProvider\AssemblyProviderInterface;
use Sendmail\Middleware\Sendmail\Recipients\ValidityEnum;
use Sendmail\Middleware\Sendmail\Recipients\MailRecipientsInterface;

use Site\ConfigurationCache;

use UnexpectedValueException;

/**
 * Description of CampaignProvider
 *
 * @author pes2704
 */
class CampaignProvider implements CampaignProviderInterface {
    
    /**
     * {@inheritDoc}
     * 
     * @param type $campaignName
     * @return array
     */
    public function getCampaignConfig($campaignName): array {
        $campaignConfig = new CampaignConfig();
        $data = $this->configData($campaignName);
        $campaignConfig->setSourceCsvFilepath($data['sourceCsvFilepath']);
        $campaignConfig->setVerifiedCsvFilepath($data['verifiedCsvFilepath']);
        $campaignConfig->setCsvFileRowIdCallback($data['csvFileRowIdCallback']);
        $campaignConfig->setEmailCallback($data['emailCallback']);
        $campaignConfig->setUserCallback($data['userCallback']);
        $campaignConfig->setValidationDegree($data['validationDegree']);
        $campaignConfig->setSendingConditionCallback($data['sendingConditionCallback']);
        $campaignConfig->setAssemblyName($data['assemblyName']);
        return $campaignConfig;
    }
    
    /**
     * Metoda slouří pro definování konfigurace jednotlivých kampaní. Vrací konfiguraci kampaně podle jména kampaně.
     * 
     * @param string $campaignName
     * @return array
     * @throws UnexpectedValueException
     */
    private function configData($campaignName) {
        switch ($campaignName) {
            case self::CAMPAIGN_ANKETY_2025:  // konstanta definována v interface
                $directory = ConfigurationCache::mail()['filesDirectory'];
                self::denyWebAccess($directory);
                $data = [
                    'sourceCsvFilepath' => $directory . "VPV_ankety_2025/VPV_ankety.csv",
                    'verifiedCsvFilepath' => $directory . "VPV_ankety_2025/VPV_ankety_validated.csv",
                    'csvFileRowIdCallback' => function($row) {return $row["Časová značka"];},
                    'emailCallback' => function($row) {return $row["E-mail:"];},
                    'userCallback' => function($row) {return isset($row["Příjmení"]) ? ($row["Příjmení"].' '.$row["Jméno"]) : $row["E-mail:"];},
                    'validationDegree' => ValidityEnum::USER,
                    'sendingConditionCallback' => function($row) {return ($row[MailRecipientsInterface::MAIL_ADDRESS_VALIDITY]>= ValidityEnum::DOMAIN);},
                    
                    'assemblyName' => AssemblyProviderInterface::ASSEMBLY_ANKETA_2025,
                ];
                break;

            default:
                throw new UnexpectedValueException("Neznámé jméno konfigurace kampaně '$campaignName'");
        }
        return $data;
    }

    /**
     * Z16: úložiště kampaní (CSV s příjemci) nesmí jít stáhnout z webu (Apache 2.4).
     * Chybějící složku nezakládá – chybějící CSV ohlásí až CampaignData.
     */
    public static function denyWebAccess(string $directory): void {
        if (!is_dir($directory)) {
            return;
        }
        $directory = rtrim($directory, '/\\');
        $parentDeny = dirname($directory) . '/.htaccess';
        if (is_file($parentDeny) && str_contains((string) @file_get_contents($parentDeny), 'Require all denied')) {
            return;
        }
        $deny = $directory . '/.htaccess';
        if (!is_file($deny) && @file_put_contents($deny, "Require all denied\n") === false && !is_file($deny)) {
            throw new \RuntimeException("Nelze zapsat zákaz přístupu k úložišti kampaní: $deny");
        }
    }
}
