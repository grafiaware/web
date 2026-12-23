<?php
namespace Container;


// kontejner
use Pes\Container\ContainerConfiguratorAbstract;
use Psr\Container\ContainerInterface;   // pro parametr closure function(ContainerInterface $c) {}

// rowdata
use Pes\Model\RowData\PdoRowData;

//builder
use Pes\Model\Builder\Sql;

// repo
use Events\Model\Context\ContextProvider;
use Status\Model\Repository\StatusSecurityRepo;

// D1 losování
use Events\Model\Dao\Lottery\LotteryDao;
use Events\Model\Dao\Scan\VisitorScanDao;
use Events\Model\Dao\Consent\VisitorConsentEventDao;
use Events\Service\Consent\VisitorConsentService;
use Events\Model\Dao\Lottery\LotteryRoundDao;
use Events\Model\Dao\Lottery\LotteryPrizeDao;
use Events\Model\Dao\Lottery\LotteryQuestionDao;
use Events\Model\Dao\Lottery\LotteryAnswerDao;
use Events\Model\Dao\Lottery\LotteryTicketDao;
use Events\Model\Dao\Lottery\VisitorCodeDao;
use Events\Model\Dao\Lottery\LotteryPresenceDao;
use Events\Model\Dao\Lottery\LotteryPresenceEventDao;
use Events\Model\Dao\Lottery\LotteryWinnerDao;
use Events\Model\Dao\Lottery\LotteryPaperTicketDao;
use Events\Service\Lottery\LotteryConfig;
use Events\Service\Lottery\LotteryService;
use Events\Service\Lottery\LotteryDrawService;
use Events\Service\Lottery\LotteryScanService;
use Events\Service\Lottery\LotteryPaperService;
use Events\Service\Lottery\CryptoRandomSource;
use Events\Model\Dao\Company\CompanyYearDao;
use Events\Service\Company\CompanyYearConfig;
use Events\Service\Company\CompanyYearService;
use Events\Model\Dao\Reservation\ReservationOfferDao;
use Events\Model\Dao\Reservation\SchoolReservationDao;
use Events\Service\Reservation\ReservationConfig;
use Events\Service\Reservation\SchoolReservationService;
use Events\Model\Dao\Promo\PromoLinkDao;
use Events\Model\Dao\Promo\PromoLinkVisitDao;
use Events\Model\Dao\Promo\PromoQrSvgDao;
use Events\Service\Promo\PosterDataService;
use Events\Service\Promo\PromoConfig;
use Events\Service\Promo\PromoLinkService;

use Events\Model\Dao\LoginDao;
use Events\Model\Hydrator\LoginHydrator;
use Events\Model\Repository\LoginRepo;

use Events\Model\Dao\RepresentativeDao;
use Events\Model\Hydrator\RepresentativeHydrator;
use Events\Model\Repository\RepresentativeRepo;

use Events\Model\Dao\EnrollDao;
use Events\Model\Hydrator\EnrollHydrator;
use Events\Model\Repository\EnrollRepo;

use Events\Model\Dao\EventDao;
use Events\Model\Hydrator\EventHydrator;
use Events\Model\Repository\EventRepo;

use Events\Model\Dao\EventContentTypeDao;
use Events\Model\Hydrator\EventContentTypeHydrator;
use Events\Model\Repository\EventContentTypeRepo;

use Events\Model\Dao\EventContentDao;
use Events\Model\Hydrator\EventContentHydrator;
use Events\Model\Repository\EventContentRepo;

use Events\Model\Dao\EventLinkPhaseDao;
use Events\Model\Hydrator\EventLinkPhaseHydrator;
use Events\Model\Repository\EventLinkPhaseRepo;

use Events\Model\Dao\EventLinkDao;
use Events\Model\Hydrator\EventLinkHydrator;
use Events\Model\Repository\EventLinkRepo;

use Events\Model\Dao\InstitutionDao;
use Events\Model\Hydrator\InstitutionHydrator;
use Events\Model\Repository\InstitutionRepo;

use Events\Model\Dao\InstitutionTypeDao;
use Events\Model\Hydrator\InstitutionTypeHydrator;
use Events\Model\Repository\InstitutionTypeRepo;

use Events\Model\Hydrator\InstitutionTypeChildHydrator;
use Events\Model\Repository\Association\InstitutionsAssociation;
use Events\Model\Repository\InstitutionTypeAggregateInstitutionRepo;

use Events\Model\Dao\CompanyDao;
use Events\Model\Hydrator\CompanyHydrator;
use Events\Model\Repository\CompanyRepo;

use Events\Model\Dao\CompanyVersionDao;
use Events\Model\Hydrator\CompanyVersionHydrator;
use Events\Model\Repository\CompanyVersionRepo;

use Events\Model\Dao\CompanyParameterDao;
use Events\Model\Hydrator\CompanyParameterHydrator;
use Events\Model\Repository\CompanyParameterRepo;

use Events\Model\Dao\CompanyAddressDao;
use Events\Model\Hydrator\CompanyAddressHydrator;
use Events\Model\Repository\CompanyAddressRepo;

use Events\Model\Dao\CompanyInfoDao;
use Events\Model\Hydrator\CompanyInfoHydrator;
use Events\Model\Repository\CompanyInfoRepo;

use Events\Model\Dao\CompanyContactDao;
use Events\Model\Hydrator\CompanyContactHydrator;
use Events\Model\Repository\CompanyContactRepo;


use Events\Model\Dao\CompanyToNetworkDao;
use Events\Model\Hydrator\CompanytoNetworkHydrator;
use Events\Model\Repository\CompanytoNetworkRepo;

use Events\Model\Dao\NetworkDao;
use Events\Model\Hydrator\NetworkHydrator;
use Events\Model\Repository\NetworkRepo;

use Events\Model\Dao\JobDao;
use Events\Model\Hydrator\JobHydrator;
use Events\Model\Repository\JobRepo;

use Events\Model\Dao\JobToTagDao;
use Events\Model\Hydrator\JobToTagHydrator;
use Events\Model\Repository\JobToTagRepo;

use Events\Model\Dao\JobTagDao;
use Events\Model\Hydrator\JobTagHydrator;
use Events\Model\Repository\JobTagRepo;

use Events\Model\Dao\PozadovaneVzdelaniDao;
use Events\Model\Hydrator\PozadovaneVzdelaniHydrator;
use Events\Model\Repository\PozadovaneVzdelaniRepo;

use Events\Model\Dao\VisitorJobRequestDao;
use Events\Model\Hydrator\VisitorJobRequestHydrator;
use Events\Model\Repository\VisitorJobRequestRepo;

use Events\Model\Dao\VisitorProfileDao;
use Events\Model\Hydrator\VisitorProfileHydrator;
use Events\Model\Repository\VisitorProfileRepo;

use Events\Model\Dao\DocumentDao;
use Events\Model\Hydrator\DocumentHydrator;
use Events\Model\Repository\DocumentRepo;

use Component\ViewModel\StatusViewModel;  // jen jméno pro službu delegáta - StatusViewModel definován v app kontejneru
use Events\Middleware\Events\ViewModel\JobViewModel;
use Events\Middleware\Events\ViewModel\RepresentativeViewModel;
use Events\Middleware\Events\ViewModel\EventContentTypeViewModel;
use Events\Middleware\Events\ViewModel\ProgramViewModel;
// database
use Pes\Database\Handler\Account;
use Pes\Database\Handler\AccountInterface;

use Pes\Database\Handler\Handler;


/**
 *
 *
 * @author pes2704
 */
class EventsModelContainerConfigurator extends ContainerConfiguratorAbstract {

    public function getParams(): iterable {
        // Účet events je ve site ConfigurationEvents::dbEvents() → EventsDbContainerConfigurator
        // (ConfigurationCache::dbEvents). Integrační testy: TestDbEventsContainerConfigurator.
        return [];
    }

    public function getFactoriesDefinitions(): iterable {
        return [];
    }

    public function getAliases(): iterable {
        return [
            AccountInterface::class => Account::class,
            AuthenticatorInterface::class => DbHashAuthenticator::class,
        ];
    }

    public function getServicesDefinitions(): iterable {
        return [
            // database
                ## pro eventsmiddleware se používá zde definovaný Account, ostatní objekty jsou společné - z App kontejneru
                Sql::class => function(ContainerInterface $c) {
                    return new Sql();
                },
            // context
            ContextProvider::class => function(ContainerInterface $c) {
                return new ContextProvider($c->has(StatusSecurityRepo::class) ? $c->get(StatusSecurityRepo::class) : null);   // G0: administrátor vidí i nezveřejněné eventy
            },

            // enroll
            EnrollDao::class => function(ContainerInterface $c) {
                return new EnrollDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            EnrollHydrator::class => function(ContainerInterface $c) {
                return new EnrollHydrator();
            },
            EnrollRepo::class => function(ContainerInterface $c) {
                return new EnrollRepo($c->get(EnrollDao::class), $c->get(EnrollHydrator::class));
            },

            // login
            LoginDao::class => function(ContainerInterface $c) {
                return new LoginDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            LoginHydrator::class => function(ContainerInterface $c) {
                return new LoginHydrator();
            },
            LoginRepo::class => function(ContainerInterface $c) {
                return new LoginRepo($c->get(LoginDao::class), $c->get(LoginHydrator::class));
            },

            // Representative
            RepresentativeDao::class => function(ContainerInterface $c) {
                return new RepresentativeDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            RepresentativeHydrator::class => function(ContainerInterface $c) {
                return new RepresentativeHydrator();
            },
            RepresentativeRepo::class => function(ContainerInterface $c) {
                return new RepresentativeRepo($c->get(RepresentativeDao::class), $c->get(RepresentativeHydrator::class));
            },

            // Event
            EventDao::class => function(ContainerInterface $c) {
                return new EventDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class, $c->get(ContextProvider::class));
            },
            EventHydrator::class => function(ContainerInterface $c) {
                return new EventHydrator();
            },
            EventRepo::class => function(ContainerInterface $c) {
                return new EventRepo($c->get(EventDao::class), $c->get(EventHydrator::class));
            },

            // EventContentType
            EventContentTypeDao::class => function(ContainerInterface $c) {
                return new EventContentTypeDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            EventContentTypeHydrator::class => function(ContainerInterface $c) {
                return new EventContentTypeHydrator();
            },
            EventContentTypeRepo::class => function(ContainerInterface $c) {
                return new EventContentTypeRepo($c->get(EventContentTypeDao::class), $c->get(EventContentTypeHydrator::class));
            },

            // EventContent
            EventContentDao::class => function(ContainerInterface $c) {
                return new EventContentDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            EventContentHydrator::class => function(ContainerInterface $c) {
                return new EventContentHydrator();
            },
            EventContentRepo::class => function(ContainerInterface $c) {
                return new EventContentRepo($c->get(EventContentDao::class), $c->get(EventContentHydrator::class));
            },

            // EventLink
            EventLinkDao::class => function(ContainerInterface $c) {
                return new EventLinkDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            EventLinkHydrator::class => function(ContainerInterface $c) {
                return new EventLinkHydrator();
            },
            EventLinkRepo::class => function(ContainerInterface $c) {
                return new EventLinkRepo($c->get(EventLinkDao::class), $c->get(EventLinkHydrator::class));
            },

            // EventLinkPhase
            EventLinkPhaseDao::class => function(ContainerInterface $c) {
                return new EventLinkPhaseDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            EventLinkPhaseHydrator::class => function(ContainerInterface $c) {
                return new EventLinkPhaseHydrator();
            },
            EventLinkPhaseRepo::class => function(ContainerInterface $c) {
                return new EventLinkPhaseRepo($c->get(EventLinkPhaseDao::class), $c->get(EventLinkPhaseHydrator::class));
            },

            //Institution
            InstitutionDao::class => function(ContainerInterface $c) {
                return new InstitutionDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            InstitutionHydrator::class => function(ContainerInterface $c) {
                return new InstitutionHydrator();
            },
            InstitutionRepo::class => function(ContainerInterface $c) {
                return new InstitutionRepo($c->get(InstitutionDao::class), $c->get(InstitutionHydrator::class));
            },

            //InstitutionType
            InstitutionTypeDao::class => function(ContainerInterface $c) {
                return new InstitutionTypeDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            InstitutionTypeHydrator::class => function(ContainerInterface $c) {
                return new InstitutionTypeHydrator();
            },
            InstitutionTypeRepo::class => function(ContainerInterface $c) {
                return new InstitutionTypeRepo($c->get(InstitutionTypeDao::class), $c->get(InstitutionTypeHydrator::class));
            },

                    
            //InstitutionTypeAggregateInstitution
            InstitutionTypeChildHydrator::class => function(ContainerInterface $c) {
                return new InstitutionTypeChildHydrator();
            },
            InstitutionTypeAggregateInstitutionRepo::class => function(ContainerInterface $c) {
                $repo = new InstitutionTypeAggregateInstitutionRepo(
                    $c->get(InstitutionTypeDao::class),
                    $c->get(InstitutionTypeHydrator::class));
                $assotiation = new InstitutionsAssociation($c->get(InstitutionRepo::class));
                $repo->registerOneToManyAssotiation($assotiation);

                return $repo;
            },                    
            LoginAggregateCredentialsRepo::class => function(ContainerInterface $c) {
                        $repo = new LoginAggregateCredentialsRepo(
                        $c->get(LoginDao::class),
                        $c->get(LoginHydrator::class)
                        );
                $assotiation = new CredentialsAssociation($c->get(CredentialsRepo::class));
                $repo->registerOneToOneAssociation($assotiation);
                return $repo;
            },
            /**/

                    
                    
                    
            //Company
            CompanyDao::class => function(ContainerInterface $c) {
                return new CompanyDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            CompanyHydrator::class => function(ContainerInterface $c) {
                return new CompanyHydrator();
            },
            CompanyRepo::class => function(ContainerInterface $c) {
                return new CompanyRepo($c->get(CompanyDao::class), $c->get(CompanyHydrator::class));
            },


            //CompanyAddress
            CompanyAddressDao::class => function(ContainerInterface $c) {
                return new CompanyAddressDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            CompanyAddressHydrator::class => function(ContainerInterface $c) {
                return new CompanyAddressHydrator();
            },
            CompanyAddressRepo::class => function(ContainerInterface $c) {
                return new CompanyAddressRepo($c->get(CompanyAddressDao::class), $c->get(CompanyAddressHydrator::class));
            },

            //CompanyInfo
            CompanyInfoDao::class => function(ContainerInterface $c) {
                return new CompanyInfoDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            CompanyInfoHydrator::class => function(ContainerInterface $c) {
                return new CompanyInfoHydrator();
            },
            CompanyInfoRepo::class => function(ContainerInterface $c) {
                return new CompanyInfoRepo($c->get(CompanyInfoDao::class), $c->get(CompanyInfoHydrator::class));
            },
                    
            //CompanyVersion
            CompanyVersionDao::class => function(ContainerInterface $c) {
                return new CompanyVersionDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            CompanyVersionHydrator::class => function(ContainerInterface $c) {
                return new CompanyVersionHydrator();
            },
            CompanyVersionRepo::class => function(ContainerInterface $c) {
                return new CompanyVersionRepo($c->get(CompanyVersionDao::class), $c->get(CompanyVersionHydrator::class));
            },
                    
            //CompanyParameter
            CompanyParameterDao::class => function(ContainerInterface $c) {
                return new CompanyParameterDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            CompanyParameterHydrator::class => function(ContainerInterface $c) {
                return new CompanyParameterHydrator();
            },
            CompanyParameterRepo::class => function(ContainerInterface $c) {
                return new CompanyParameterRepo($c->get(CompanyParameterDao::class), $c->get(CompanyParameterHydrator::class));
            },        

            //CompanyContact
            CompanyContactDao::class => function(ContainerInterface $c) {
                return new CompanyContactDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            CompanyContactHydrator::class => function(ContainerInterface $c) {
                return new CompanyContactHydrator();
            },
            CompanyContactRepo::class => function(ContainerInterface $c) {
                return new CompanyContactRepo($c->get(CompanyContactDao::class), $c->get(CompanyContactHydrator::class));
            },

            //CompanyToNetwork
            CompanyToNetworkDao::class => function(ContainerInterface $c) {
                return new CompanyToNetworkDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            CompanytoNetworkHydrator::class => function(ContainerInterface $c) {
                return new CompanytoNetworkHydrator();
            },
            CompanytoNetworkRepo::class => function(ContainerInterface $c) {
                return new CompanytoNetworkRepo($c->get(CompanyToNetworkDao::class), $c->get(CompanytoNetworkHydrator::class));
            },
                    
            //Network
            NetworkDao::class => function(ContainerInterface $c) {
                return new NetworkDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            NetworkHydrator::class => function(ContainerInterface $c) {
                return new NetworkHydrator();
            },
            NetworkRepo::class => function(ContainerInterface $c) {
                return new NetworkRepo($c->get(NetworkDao::class), $c->get(NetworkHydrator::class));
            },
                    
            //Job
            JobDao::class => function(ContainerInterface $c) {
                return new JobDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            JobHydrator::class => function(ContainerInterface $c) {
                return new JobHydrator();
            },
            JobRepo::class => function(ContainerInterface $c) {
                return new JobRepo($c->get(JobDao::class), $c->get(JobHydrator::class));
            },

            //JobToTag
            JobToTagDao::class => function(ContainerInterface $c) {
                return new JobToTagDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            JobToTagHydrator::class => function(ContainerInterface $c) {
                return new JobToTagHydrator();
            },
            JobToTagRepo::class => function(ContainerInterface $c) {
                return new JobToTagRepo($c->get(JobToTagDao::class), $c->get(JobToTagHydrator::class));
            },

            //JobTag
            JobTagDao::class => function(ContainerInterface $c) {
                return new JobTagDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            JobTagHydrator::class => function(ContainerInterface $c) {
                return new JobTagHydrator();
            },
            JobTagRepo::class => function(ContainerInterface $c) {
                return new JobTagRepo($c->get(JobTagDao::class), $c->get(JobTagHydrator::class));
            },


            //PozadovaneVzdelani
            PozadovaneVzdelaniDao::class => function(ContainerInterface $c) {
                return new PozadovaneVzdelaniDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            PozadovaneVzdelaniHydrator::class => function(ContainerInterface $c) {
                return new PozadovaneVzdelaniHydrator();
            },
            PozadovaneVzdelaniRepo::class => function(ContainerInterface $c) {
                return new PozadovaneVzdelaniRepo($c->get(PozadovaneVzdelaniDao::class), $c->get(PozadovaneVzdelaniHydrator::class));
            },


            //Visitor
            VisitorJobRequestDao::class => function(ContainerInterface $c) {
                return new VisitorJobRequestDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            VisitorJobRequestHydrator::class => function(ContainerInterface $c) {
                return new VisitorJobRequestHydrator();
            },
            VisitorJobRequestRepo::class => function(ContainerInterface $c) {
                return new VisitorJobRequestRepo($c->get(VisitorJobRequestDao::class), $c->get(VisitorJobRequestHydrator::class));
            },

            // D1 losování (docs/vp/zadani/D1.md)
            LotteryService::class => function(ContainerInterface $c) {
                return new LotteryService(
                    $c->get(LotteryDao::class), $c->get(LotteryRoundDao::class), $c->get(LotteryPrizeDao::class),
                    $c->get(LotteryQuestionDao::class), $c->get(LotteryAnswerDao::class), $c->get(LotteryTicketDao::class),
                    $c->get(VisitorCodeDao::class), $c->get(LotteryPresenceDao::class), $c->get(LotteryPresenceEventDao::class),
                    $c->get(LotteryWinnerDao::class), LotteryConfig::fromConfiguration(), new CryptoRandomSource());
            },
            LotteryDrawService::class => function(ContainerInterface $c) {
                return new LotteryDrawService($c->get(LotteryService::class), $c->get(LotteryWinnerDao::class), new CryptoRandomSource());
            },
            LotteryScanService::class => function(ContainerInterface $c) {
                return new LotteryScanService($c->get(LotteryService::class), $c->get(LotteryPaperService::class));
            },
            LotteryPaperService::class => function(ContainerInterface $c) {
                return new LotteryPaperService($c->get(LotteryService::class), $c->get(LotteryPaperTicketDao::class), new CryptoRandomSource());
            },
            LotteryPaperTicketDao::class => function(ContainerInterface $c) {
                return new LotteryPaperTicketDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            // R1 (#48): rezervace pro školy
            SchoolReservationService::class => function(ContainerInterface $c) {
                return new SchoolReservationService($c->get(ReservationOfferDao::class), $c->get(SchoolReservationDao::class),
                    ReservationConfig::fromConfiguration());
            },
            ReservationOfferDao::class => function(ContainerInterface $c) {
                return new ReservationOfferDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            SchoolReservationDao::class => function(ContainerInterface $c) {
                return new SchoolReservationDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            // I0 (#181): firmy po ročnících
            CompanyYearService::class => function(ContainerInterface $c) {
                return new CompanyYearService($c->get(CompanyYearDao::class), CompanyYearConfig::fromConfiguration());
            },
            CompanyYearDao::class => function(ContainerInterface $c) {
                return new CompanyYearDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            // F2 (#47): trvalé odkazy s měřením
            PromoLinkService::class => function(ContainerInterface $c) {
                return new PromoLinkService($c->get(PromoLinkDao::class), $c->get(PromoLinkVisitDao::class), PromoConfig::fromConfiguration());
            },
            PromoLinkDao::class => function(ContainerInterface $c) {
                return new PromoLinkDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            PromoLinkVisitDao::class => function(ContainerInterface $c) {
                return new PromoLinkVisitDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            // F3 (#47): QR z QRdirectoru (SVG) a podklad plakátu
            PromoQrSvgDao::class => function(ContainerInterface $c) {
                return new PromoQrSvgDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            PosterDataService::class => function(ContainerInterface $c) {
                return new PosterDataService($c->get(PromoLinkDao::class), $c->get(PromoQrSvgDao::class), $c->get(PromoLinkService::class));
            },
            LotteryDao::class => function(ContainerInterface $c) {
                return new LotteryDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            LotteryRoundDao::class => function(ContainerInterface $c) {
                return new LotteryRoundDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            LotteryPrizeDao::class => function(ContainerInterface $c) {
                return new LotteryPrizeDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            LotteryQuestionDao::class => function(ContainerInterface $c) {
                return new LotteryQuestionDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            LotteryAnswerDao::class => function(ContainerInterface $c) {
                return new LotteryAnswerDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            LotteryTicketDao::class => function(ContainerInterface $c) {
                return new LotteryTicketDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            // B1 (#234): evidence skenů vstupenek
            \Events\Model\Dao\Stand\StandContactDao::class => function(ContainerInterface $c) {   // B3 stánek
                return new \Events\Model\Dao\Stand\StandContactDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            \Events\Service\Stand\StandContactService::class => function(ContainerInterface $c) {
                return new \Events\Service\Stand\StandContactService($c->get(\Events\Model\Dao\Stand\StandContactDao::class),
                    $c->get(\Events\Service\Lottery\LotteryService::class));
            },
            // H2c, H2d (#332, #333): dokumenty s typem v profilu a u zájmu o pozici
            \Events\Model\Dao\Document\DocumentTypeDao::class => function(ContainerInterface $c) {
                return new \Events\Model\Dao\Document\DocumentTypeDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            \Events\Model\Dao\Document\VisitorProfileDocumentDao::class => function(ContainerInterface $c) {
                return new \Events\Model\Dao\Document\VisitorProfileDocumentDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            \Events\Model\Dao\Document\VisitorJobRequestDocumentDao::class => function(ContainerInterface $c) {
                return new \Events\Model\Dao\Document\VisitorJobRequestDocumentDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            VisitorConsentEventDao::class => function(ContainerInterface $c) {   // C1 souhlasy
                return new VisitorConsentEventDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            VisitorConsentService::class => function(ContainerInterface $c) {
                return new VisitorConsentService($c->get(VisitorConsentEventDao::class), \Access\Consent\ConsentConfig::fromConfiguration());
            },
            VisitorScanDao::class => function(ContainerInterface $c) {
                return new VisitorScanDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            VisitorCodeDao::class => function(ContainerInterface $c) {
                return new VisitorCodeDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            LotteryPresenceDao::class => function(ContainerInterface $c) {
                return new LotteryPresenceDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            LotteryPresenceEventDao::class => function(ContainerInterface $c) {
                return new LotteryPresenceEventDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            LotteryWinnerDao::class => function(ContainerInterface $c) {
                return new LotteryWinnerDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            VisitorProfileDao::class => function(ContainerInterface $c) {
                return new VisitorProfileDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            VisitorProfileHydrator::class => function(ContainerInterface $c) {
                return new VisitorProfileHydrator();
            },
            VisitorProfileRepo::class => function(ContainerInterface $c) {
                return new VisitorProfileRepo($c->get(VisitorProfileDao::class), $c->get(VisitorProfileHydrator::class));
            },

                    
            DocumentDao::class => function(ContainerInterface $c) {
                return new DocumentDao($c->get(Handler::class), $c->get(Sql::class), PdoRowData::class);
            },
            DocumentHydrator::class => function(ContainerInterface $c) {
                return new DocumentHydrator();
            },
            DocumentRepo::class => function(ContainerInterface $c) {
                return new DocumentRepo($c->get(DocumentDao::class), $c->get(DocumentHydrator::class));
            },
            JobViewModel::class => function(ContainerInterface $c) {
                return new JobViewModel(
                        $c->get(CompanyRepo::class),
                        $c->get(JobRepo::class), 
                        $c->get(JobToTagRepo::class),
                        $c->get(JobTagRepo::class),
                        $c->get(PozadovaneVzdelaniRepo::class)
                        );
            },

            RepresentativeViewModel::class => function(ContainerInterface $c) {
                return new RepresentativeViewModel(
                        $c->get(StatusViewModel::class),
                        $c->get(CompanyRepo::class), 
                        $c->get(RepresentativeRepo::class)
                        );
            },
            EventContentTypeViewModel::class => function(ContainerInterface $c) {
                return new EventContentTypeViewModel(
                        $c->get(StatusViewModel::class),
                        $c->get(EventContentTypeRepo::class)
                        );
            },
            ProgramViewModel::class => function(ContainerInterface $c) {
                return new ProgramViewModel(
                        $c->get(EventRepo::class),
                        $c->get(EventContentRepo::class),
                        $c->get(EventContentTypeRepo::class),
                        $c->get(InstitutionRepo::class),
                        $c->get(InstitutionTypeRepo::class),
                        $c->get(EventLinkRepo::class),
                        $c->get(EventLinkPhaseRepo::class),
                        $c->get(EnrollRepo::class)
                        );
            },
        ];
    }

    public function getServicesOverrideDefinitions(): iterable {
        return [
            ## !!!!!! Objekty Account a Handler musí být v kontejneru vždy definovány jako service (tedy vytvářeny jako singleton) a nikoli
            #         jako factory. Pokud definuji jako factory, múže vzniknou řada objektů Account a Handler, které vznikly s použití
            #         údajů jméno a hesli k databázovému účtu. Tyto údaje jsou obvykle odvozovány od uživatele přihlášeného  k aplikaci.
            #         Při odhlášení uživatele, tedy při změně bezpečnostního kontextu je pak nutné smazat i takové objety, jinak může dojít
            #         k přístupu k databázi i po odhlášení uživatele. Takové smazání není možné zajistit, pokud objektů Account a Handler vznikne více.
            ##
            // database account
            Account::class => function(ContainerInterface $c) {
                $account = new Account($c->get('events.db.account.everyone.name'), $c->get('events.db.account.everyone.password'));
                return $account;
            },
        ];
    }
}
