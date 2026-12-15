<?php
/**
 * Prints each line that the client writes to the server, up to the end of
 * the process. The argument selects the scenario.
 *
 * @author     David Dreschner
 * @category   Horde
 * @license    http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package    Imap_Client
 * @subpackage UnitTests
 */

require __DIR__ . '/../../../../../vendor/autoload.php';

$socket = new Horde_Imap_Client_Stub_ReconnectingSocket(array(
    'username' => 'user',
));
$socket->login();

switch ($argv[1]) {
case 'fatal':
    eval('function horde_imap_client_fatal() {} function horde_imap_client_fatal() {}');
    break;

case 'reuse':
    register_shutdown_function(function () use ($socket) {
        echo "shutdown function\n";
        $socket->login();
    });
    break;

default:
    throw new InvalidArgumentException('Unknown scenario: ' . $argv[1]);
}
