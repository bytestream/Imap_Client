<?php
/**
 * Prints each line that clients write to the server, up to the end of the
 * process. The argument selects the scenario. PHP errors become exceptions,
 * so that they change the exit status.
 *
 * @author     David Dreschner
 * @category   Horde
 * @license    http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package    Imap_Client
 * @subpackage UnitTests
 */

require __DIR__ . '/../../../../../vendor/autoload.php';

set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

function horde_imap_client_create_socket($fail = false)
{
    $connection = new Horde_Imap_Client_Stub_PrintingConnection(
        array('* BYE Logging out', '1 OK Logout completed.'),
        true
    );
    $connection->fail = $fail;
    $socket = new Horde_Imap_Client_Stub_ReconnectingSocket(array(
        'password' => 'pass',
        'username' => 'user',
    ));
    $socket->setConnection($connection);
    $socket->setAuthenticated();
    return $socket;
}

switch ($argv[1]) {
case 'fatal':
    $socket = horde_imap_client_create_socket();
    eval('function horde_imap_client_fatal() {} function horde_imap_client_fatal() {}');
    break;

case 'exception':
    $failing = horde_imap_client_create_socket(true);
    $socket = horde_imap_client_create_socket();
    register_shutdown_function(function () {
        echo "shutdown function\n";
    });
    break;

case 'exception-handler':
    set_exception_handler(function ($e) {
        fwrite(STDERR, $e->getMessage() . "\n");
    });
    $failing = horde_imap_client_create_socket(true);
    $failing2 = horde_imap_client_create_socket(true);
    break;

case 'pop3-deleted':
    $connection = new Horde_Imap_Client_Stub_Pop3Connection(array('+OK', '+OK'));
    Horde_Imap_Client_Stub_Pop3::createWithDeletion($connection);
    gc_collect_cycles();
    register_shutdown_function(function () use ($connection) {
        echo implode("\n", $connection->written), "\n";
    });
    break;

case 'dropped':
    $socket = horde_imap_client_create_socket();
    unset($socket);
    gc_collect_cycles();
    break;

case 'exception-client':
case 'shutdown-function':
    $socket = horde_imap_client_create_socket($argv[1] === 'exception-client');
    register_shutdown_function(function () {
        echo "shutdown function\n";
        $GLOBALS['created'] = horde_imap_client_create_socket();
    });
    break;

case 'exit':
    $socket = horde_imap_client_create_socket();
    register_shutdown_function(function () {
        echo "exit\n";
        exit(0);
    });
    break;

case 'reuse':
    $socket = horde_imap_client_create_socket();
    register_shutdown_function(function () use ($socket) {
        echo "shutdown function\n";
        $socket->login();
    });
    break;

case 'end':
    $socket = horde_imap_client_create_socket();
    break;

default:
    throw new InvalidArgumentException('Unknown scenario: ' . $argv[1]);
}
