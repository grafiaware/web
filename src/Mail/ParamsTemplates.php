<?php

namespace Mail;

use Pes\Mail\Assembly;
use Pes\Mail\AssemblyInterface;
use Pes\Mail\Assembly\Host;
use Pes\Mail\Assembly\SmtpConnection;
use Pes\Mail\Assembly\Headers;
use Pes\Mail\ParamsTemplatesAbstract;

/**
 * Konkrétní SMTP šablony webu. Hodnoty dříve žily v Pes\Mail\ParamsTemplates.
 *
 * Klíče: smtp4dev, smtp4devIntegrationTest, itGrafiaGmail, najdisi, najdisiWebSMTP, grafiaInterni.
 */
class ParamsTemplates extends ParamsTemplatesAbstract {

    /**
     * @throws \InvalidArgumentException když jméno šablony není známé
     */
    protected static function create(string $name): AssemblyInterface {
        return match ($name) {
            'smtp4dev' => self::smtp4dev(),
            'smtp4devIntegrationTest' => self::smtp4devIntegrationTest(),
            'itGrafiaGmail' => self::itGrafiaGmail(),
            'najdisi' => self::najdisi(),
            'najdisiWebSMTP' => self::najdisiWebSMTP(),
            'grafiaInterni' => self::grafiaInterni(),
            default => throw new \InvalidArgumentException("Neznámá mail šablona '$name'."),
        };
    }

    /**
     * Parametry pro odesílání prostřednictvím smtp.gmail.com
     * Pro přihlášení k SMTP serveru se používají údaje emailového účtu it.grafia@gmail.com
     *
     * Parametry neobsahují: Content a Party, tyto porametry musí být doplněy.
     *
     * @return Assembly
     */
    private static function smtp4dev() {

        $params = new Assembly();
        $params
            ->setHost(
                    (new Host())
                        ->setHost('localhost')
                    )
            ->setSmtp(
                    (new SmtpConnection())
                        ->setSmtpAuth(true)
                        ->setUserName('pes@localhost')
                        ->setPassword('Heslo')
                        ->setEncryption(SmtpConnection::NONE)
                    )
            ->setHeaders(
                    (new Headers())
                        ->setHeaders(['X-Mailer' => 'web mail test'])
                    )
            ;

        return $params;
    }
    //-----------------------------------------------------------------------------------------------------------------------
    /**
     * Parametry pro integrační testy odesílání mailů přes lokální fake SMTP (smtp4dev apod.).
     *
     * @return Assembly
     */
    private static function smtp4devIntegrationTest() {

        $params = new Assembly();
        $params
            ->setHost(
                    (new Host())
                        ->setHost('localhost')
                    )
            ->setSmtp(
                    (new SmtpConnection())
                        ->setSmtpAuth(true)
                        ->setUserName('test@localhost')
                        ->setPassword('test')
                        ->setEncryption(SmtpConnection::NONE)
                    )
            ->setHeaders(
                    (new Headers())
                        ->setHeaders(['X-Mailer' => 'pes-mail-integration-test'])
                    )
            ;

        return $params;
    }
    //-----------------------------------------------------------------------------------------------------------------------
    /**
     * Parametry pro odesílání prostřednictvím smtp.gmail.com
     * Pro přihlášení k SMTP serveru se používají údaje emailového účtu it.grafia@gmail.com
     *
     * Parametry neobsahují: Content a Party, tyto porametry musí být doplněy.
     *
     * @return Assembly
     */
    private static function itGrafiaGmail() {

        $params = new Assembly();
        $params
            ->setHost(
                    (new Host())
                        ->setHost('smtp.gmail.com')
                    )
            ->setSmtp(
                    (new SmtpConnection())
                        ->setSmtpAuth(true)
                        ->setUserName('it.grafia@gmail.com')
                        ->setPassword('ItDiskAdmin')
                        ->setEncryption(SmtpConnection::STARTTLS)
                    )
            ->setHeaders(
                    (new Headers())
                        ->setHeaders(['X-Mailer' => 'web mail'])
                    )
            ;

        return $params;
    }
    //-----------------------------------------------------------------------------------------------------------------------

    /**
     * Parametry pro odesílání prostřednictvím smtp.cesky-hosting.cz
     * Pro přihlášení k SMTP serveru se používají údaje emailového účtu 'info@najdisi.cz' zřízeného na doméně najdisi.cz
     *
     * Parametry neobsahují: Content a Party, tyto porametry musí být doplněy.
     *
     * @return Assembly
     */
    private static function najdisi() {
         // funkční na hostingu
        $params = new Assembly();
        $params
            ->setHost(
                    (new Host())
                        ->setHost('smtp.cesky-hosting.cz')
                    )
            ->setSmtp(
                    (new SmtpConnection())
                        ->setSmtpAuth(true)
                        ->setUserName('info@najdisi.cz')
                        ->setPassword('Kostrčnenihouba')
                        ->setEncryption(SmtpConnection::SMTPS)
                    )
            ->setHeaders(
                    (new Headers())
                        ->setHeaders(['X-Mailer' => 'web mail'])
                    )
            ;

        return $params;
    }

    private static function najdisiWebSMTP() {
        // není nastaveno SMTP => používá PHP funkci mail()
        $params = new Assembly();
        $params
            ->setHost(
                    (new Host())
                        ->setHost('websmtp.cesky-hosting.cz')
                    )
            ->setHeaders(
                    (new Headers())
                        ->setHeaders(['X-Mailer' => 'web mail'])
                    )
            ;

        return $params;
    }
    //-----------------------------------------------------------------------------------------------------------------------
    /**
     * Parametry pro odesílání prostřednictvím smtp.cesky-hosting.cz
     * Pro přihlášení k SMTP serveru se používají údaje emailového účtu 'info@najdisi.cz' zřízeného na doméně najdisi.cz
     *
     * Parametry neobsahují: Content a Party, tyto porametry musí být doplněy.
     *
     * @return Assembly
     */
    private static function grafiaInterni() {

        $params = new Assembly();
        $params
            ->setHost(
                    (new Host())
                        ->setHost('posta.grafia.cz')
//                        ->setHost('localhost')
                    )
            ->setSmtp(
                    (new SmtpConnection())
                        ->setSmtpAuth(true)
                        ->setUserName('allmail')
                        ->setPassword('Liamlla123')
                        ->setEncryption(SmtpConnection::NONE)
                    )
            ->setHeaders(
                    (new Headers())
                        ->setHeaders(['X-Mailer' => 'web mail'])
                    )
            ;

        return $params;
    }
}
