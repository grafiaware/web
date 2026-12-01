<?php
use Pes\Core\Text\Text;
use Pes\Core\Text\Html;
use Pes\View\Renderer\PhpTemplateRendererInterface;
echo Html::p(Html::tag('a', 
                    [
                        'href'=>"sendmail/v1/sendmailVS",
                    ],
        "sendmailVS Ťuk!"
                ));
echo Html::p(Html::tag('form', 
                    [
                        'method'=>'POST',
                        'action'=>"build/testmail",   // #201: testovací e-mail je v Build panelu (vyžaduje přihlášení do /build)
                    ],
                    Html::tag('button', ['type'=>'submit'],
                    "testmail Ťuk!")
                ));

echo "-------------------------------------------";
echo Html::p(Html::tag('form', 
                    [
                        'method'=>'POST',
//                        'action'=>"events/v1/job/:jobId/jobrequest/:loginloginname/send",   
                        'action'=>"events/v1/job/6/jobrequest/visitor/send",   // zde napsat konkretni promenne

                    ],
                    Html::tag('button', ['type'=>'submit'],
                    "jobRequestMail")
                ));
