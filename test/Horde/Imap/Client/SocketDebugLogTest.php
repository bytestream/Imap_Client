<?php
/**
 * Tests that the debug log doesn't contain the login data of the client.
 *
 * @author     David Dreschner
 * @category   Horde
 * @license    http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package    Imap_Client
 * @subpackage UnitTests
 */

class Horde_Imap_Client_SocketDebugLogTest extends \PHPUnit\Framework\TestCase
{
    public function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/Stub/ScriptedServer.php';
        require_once __DIR__ . '/Stub/Socket.php';
    }

    /**
     * @dataProvider imapLoginProvider
     */
    public function testImapLogin($capability, array $responses)
    {
        $log = fopen('php://memory', 'w+');
        $connection = new class (array_merge(
            array('* CAPABILITY IMAP4rev1 LOGINDISABLED ' . $capability, '1 OK CAPABILITY completed.'),
            $responses,
            array('2 NO Login failed.')
        ), $log) extends Horde_Imap_Client_Socket_Connection_Socket {
            use Horde_Imap_Client_Stub_ScriptedServer;
        };
        $client = new Horde_Imap_Client_Stub_Socket(array(
            'debug' => $log,
            'password' => 'pencil',
            'username' => 'user',
            'xoauth2_token' => 'c2VjcmV0'
        ));
        $client->setConnection($connection);

        try {
            $client->login();
            $this->fail('login() must fail.');
        } catch (Horde_Imap_Client_Exception $e) {
            $this->assertSame($e::LOGIN_AUTHENTICATIONFAILED, $e->getCode());
        }

        $this->assertNotLogged($connection->lastWord(), $log);
    }

    public function imapLoginProvider()
    {
        $challenge = function ($clientFirst) {
            $nonce = substr(strrchr(base64_decode($clientFirst), '='), 1);
            return '+ ' . base64_encode('r=' . $nonce . 'server,s=c2FsdA==,i=1');
        };

        return array(
            array('AUTH=CRAM-MD5', array('+ Y2hhbGxlbmdl')),
            array('AUTH=PLAIN', array('+ ')),
            array('AUTH=SCRAM-SHA-1 SASL-IR', array($challenge)),
            array('AUTH=SCRAM-SHA-1', array('+ ', $challenge)),
            array('AUTH=XOAUTH2 SASL-IR', array()),
            array('AUTH=XOAUTH2', array('+ '))
        );
    }

    public function testApopLogin()
    {
        $log = fopen('php://memory', 'w+');
        $connection = new class (array('+OK', '.', '+OK Logged in.', '+OK'), $log) extends Horde_Imap_Client_Socket_Connection_Pop3 {
            use Horde_Imap_Client_Stub_ScriptedServer;
        };
        $client = new class (array(
            'debug' => $log,
            'password' => 'pencil',
            'username' => 'user'
        )) extends Horde_Imap_Client_Socket_Pop3 {
            public function setConnection($connection)
            {
                $this->_connection = $connection;
                $this->_temp['pop3timestamp'] = '<1@example.com>';
            }
        };
        $client->setConnection($connection);
        $client->login();
        $loginData = $connection->lastWord();
        $client->logout();

        $this->assertNotLogged($loginData, $log);
    }

    private function assertNotLogged($loginData, $log)
    {
        $log = stream_get_contents($log, -1, 0);

        $this->assertStringNotContainsString($loginData, $log);
        $this->assertStringContainsString('(username: user)]', $log);
    }
}
