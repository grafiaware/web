<?php
/**
 * #170 (ADR 004): kaskádní loader menu administrace – jako loadery menu Red v telo/svislemenu.php
 * (data-nav-target-id = cíl obsahu, se kterým pracuje menuSwap.js).
 */
use Pes\Core\Text\Html;

/** @var string $class */
/** @var string $dataRedApiUri */
/** @var string $dataNavTargetId */
echo Html::tag('div', ['class' => $class, 'data-red-apiuri' => $dataRedApiUri, 'data-nav-target-id' => $dataNavTargetId]);
