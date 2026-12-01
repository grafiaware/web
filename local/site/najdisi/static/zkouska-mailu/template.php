<?php
use Pes\Core\Text\Text;
use Pes\Core\Text\Html;
use Pes\View\Renderer\PhpTemplateRendererInterface;
echo Html::p(Html::tag('a', 
                    [
                        'href'=>"authmail/v1/sendmailVS",   // #201: dřív sendmail/…; routa sendmailVS neexistuje (nebyla ani v /sendmail)
                    ],
        "sendmailVS Ťuk!"
                ));
echo Html::p(Html::tag('form', 
                    [
                        'method'=>'POST',
                        'action'=>"authmail/v1/testmail",   // #201: vyžaduje roli build_operator (OperatorAccess, jako /build); formulář je i na /authmail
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
