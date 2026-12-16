<?php
// Only in the disposable release stack. Reuse its synthetic ticket and mail settings.
ob_start();
require '/usr/local/bin/e2e-fixture.php';
$data = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
$user = new User();
if (!$user->getFromDBbyName('glpi')) {
    throw new RuntimeException('Missing local admin');
}
$_SESSION['glpiID'] = $user->getID();
$_SESSION['glpiactiveentities_string'] = '0';
$data['entity'] = (new Entity())->add(['name' => 'Sample team', 'entities_id' => 0]);
$data['article'] = (new KnowbaseItem())->add([
    'name' => 'Sample guide', 'answer' => '<h1>Reading guide</h1><p>Sample article</p>',
]);
$data['search'] = (new SavedSearch())->add([
    'name' => 'Sample tickets', 'itemtype' => Ticket::class, 'users_id' => $user->getID(),
    'type' => SavedSearch::SEARCH, 'is_private' => 0, 'is_recursive' => 1, 'entities_id' => 0,
    'url' => '/front/ticket.php?criteria[0][field]=12&criteria[0][searchtype]=equals&criteria[0][value]=all&criteria[0][link]=AND',
]);
if (in_array(false, $data, true)) {
    throw new RuntimeException('Could not create Superpowers fixtures');
}
echo json_encode($data, JSON_THROW_ON_ERROR) . PHP_EOL;
