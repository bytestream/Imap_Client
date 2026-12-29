<?php
/**
 * Tests for the connection to a POP3 server.
 *
 * @author     David Dreschner
 * @category   Horde
 * @license    http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package    Imap_Client
 * @subpackage UnitTests
 */

class Horde_Imap_Client_SocketPop3Test extends \PHPUnit\Framework\TestCase
{
    /**
     * @dataProvider lineBreakProvider
     */
    public function testWriteRejectsLineBreaks($command)
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        list($host, $port) = explode(':', stream_socket_get_name($server, false));
        $connection = new Horde_Imap_Client_Socket_Connection_Pop3(
            $host, $port, 1, false, array(), array('debug' => new Horde_Support_Stub())
        );
        $stream = stream_socket_accept($server);
        stream_set_blocking($stream, false);

        try {
            $connection->write($command);
            $this->fail('write() must reject the command.');
        } catch (Horde_Imap_Client_Exception $e) {
            $this->assertSame('', stream_get_contents($stream));
        }
    }

    public function lineBreakProvider()
    {
        return array(
            array("USER user\r\nNOOP"),
            array("USER user\nNOOP"),
            array("USER user\rNOOP"),
            array("USER user\0")
        );
    }
}
