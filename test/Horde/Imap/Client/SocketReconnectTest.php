<?php
/**
 * Tests for clients that connect more than once.
 *
 * @author     David Dreschner
 * @category   Horde
 * @license    http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package    Imap_Client
 * @subpackage UnitTests
 */

class Horde_Imap_Client_SocketReconnectTest extends \PHPUnit\Framework\TestCase
{
    /** @var resource */
    private $server;

    public function tearDown(): void
    {
        if (is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
        parent::tearDown();
    }

    /**
     * @dataProvider lostConnectionProvider
     */
    public function testLoginAfterLostConnection($lastCommand, $lang = null)
    {
        $socket = new Horde_Imap_Client_Socket(array(
            'hostspec' => '127.0.0.1',
            'lang' => $lang,
            'password' => 'pass',
            'port' => $this->startServer($lastCommand),
            'username' => 'user',
        ));
        try {
            $socket->login();
            $this->fail('The server must close the first connection.');
        } catch (Horde_Imap_Client_Exception $e) {
            $this->assertSame(Horde_Imap_Client_Exception::DISCONNECT, $e->getCode());
        }

        $socket->login();

        /* The server doesn't offer IDLE in its greeting. */
        $this->assertTrue($socket->capability->query('IDLE'));
    }

    public function lostConnectionProvider()
    {
        return array(
            'lost during the login' => array('LOGIN'),
            'lost after the login' => array('CAPABILITY'),
            'lost after the login, language refused' => array('CAPABILITY', array('de')),
        );
    }

    public function testPreauthenticatedConnection()
    {
        $socket = new Horde_Imap_Client_Socket(array(
            'hostspec' => '127.0.0.1',
            'password' => 'pass',
            'port' => $this->startServer('LOGIN', 'PREAUTH'),
            'username' => 'user',
        ));

        $socket->login();
        $this->assertTrue($socket->capability->query('IDLE'));

        $socket->logout();
        $socket->login();
        $this->assertTrue($socket->capability->query('IDLE'));
    }

    /**
     * @return integer  The port of the server.
     */
    private function startServer($lastCommand, $greeting = 'OK')
    {
        if (PHP_SAPI !== 'cli') {
            $this->markTestSkipped('Runs a script with the PHP CLI.');
        }

        $this->server = proc_open(
            array(
                PHP_BINARY,
                '-d',
                'display_errors=stderr',
                __DIR__ . '/fixtures/login_server.php',
                $lastCommand,
                $greeting
            ),
            array(1 => array('pipe', 'w')),
            $pipes
        );
        $this->assertIsResource($this->server);

        return (int)explode(':', fgets($pipes[1]))[1];
    }
}
