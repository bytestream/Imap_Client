<?php
/**
 * IMAP server for two connections. The arguments are the command at which it
 * closes the first connection, and the status in both greetings. Refuses each
 * LANGUAGE. Prints its address.
 *
 * @author     David Dreschner
 * @category   Horde
 * @license    http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package    Imap_Client
 * @subpackage UnitTests
 */

$greeting = $argv[2];
$server = stream_socket_server('tcp://127.0.0.1:0');
echo stream_socket_get_name($server, false) . "\n";

foreach (array($argv[1], null) as $lastCommand) {
    $client = stream_socket_accept($server, 10);
    fwrite($client, "* $greeting [CAPABILITY IMAP4rev1 LANGUAGE] Ready.\r\n");
    while (($line = fgets($client)) !== false) {
        list($tag, $command) = explode(' ', trim($line));
        if ($command === $lastCommand) {
            break;
        }
        if ($command === 'CAPABILITY') {
            fwrite($client, "* CAPABILITY IMAP4rev1 IDLE LANGUAGE\r\n");
        }
        fwrite($client, $tag . ($command === 'LANGUAGE' ? ' NO' : ' OK') . " Completed.\r\n");
    }
    fclose($client);
}
