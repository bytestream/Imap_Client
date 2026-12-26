<?php
/**
 * Tests for the login mechanisms of the POP3 client.
 *
 * @author     David Dreschner
 * @category   Horde
 * @license    http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package    Imap_Client
 * @subpackage UnitTests
 */

class Horde_Imap_Client_SocketPop3LoginTest extends \PHPUnit\Framework\TestCase
{
    /* CRAM-MD5 exchange from RFC 2195 [2]. */
    const USERNAME = 'tim';
    const PASSWORD = 'tanstaaftanstaaf';
    const CRAM_CHALLENGE = 'PDE4OTYuNjk3MTcwOTUyQHBvc3RvZmZpY2UucmVzdG9uLm1jaS5uZXQ+';
    const CRAM_RESPONSE = 'dGltIGI5MTNhNjAyYzdlZGE3YTQ5NWI0ZTZlNzMzNGQzODkw';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once __DIR__ . '/Stub/Pop3Connection.php';
    }

    public function testCramMd5Login()
    {
        $connection = $this->createConnection('CRAM-MD5', array(
            '+ ' . self::CRAM_CHALLENGE,
            '+OK Logged in.'
        ));
        $this->createClient($connection)->login();

        $this->assertSame(
            array('CAPA', 'AUTH CRAM-MD5', self::CRAM_RESPONSE),
            $connection->written
        );
    }

    public function testDigestMd5Login()
    {
        $connection = $this->createConnection('DIGEST-MD5', array(
            $this->digestMd5Challenge(),
            function (array $written) {
                preg_match('/cnonce="([^"]+)"/', base64_decode($written[2]), $match);
                $a1 = md5(self::USERNAME . ':realm:' . self::PASSWORD, true) . ':nonce:' . $match[1];
                return '+ ' . base64_encode('rspauth=' . md5(
                    md5($a1) . ':nonce:00000001:' . $match[1] . ':auth:' . md5(':pop/pop.example.com')
                ));
            },
            '+OK Logged in.'
        ));
        $this->createClient($connection)->login();

        $this->assertCount(4, $connection->written);
        $this->assertSame('', $connection->written[3]);
    }

    public function testScramSha1Login()
    {
        $connection = $this->createConnection('SCRAM-SHA-1', array(
            $this->scramChallenge(),
            function (array $written) {
                // Without 'AUTH SCRAM-SHA-1 ' and the 'n,,' in front.
                $clientFirst = substr(base64_decode(substr($written[1], 17)), 3);
                $serverFirst = base64_decode(substr($this->scramChallenge()($written), 2));
                $clientFinal = strstr(base64_decode($written[2]), ',p=', true);
                $key = hash_hmac(
                    'sha1',
                    'Server Key',
                    hash_pbkdf2('sha1', self::PASSWORD, 'salt', 1, 20, true),
                    true
                );
                return '+ ' . base64_encode('v=' . base64_encode(
                    hash_hmac('sha1', $clientFirst . ',' . $serverFirst . ',' . $clientFinal, $key, true)
                ));
            },
            '+OK Logged in.'
        ));
        $this->createClient($connection)->login();

        $this->assertCount(4, $connection->written);
        $this->assertSame('', $connection->written[3]);
    }

    public function testLoginStopsWhenServerFailsDigestMd5Verification()
    {
        $this->assertLoginStops($this->createConnection('DIGEST-MD5', array(
            $this->digestMd5Challenge(),
            '+ ' . base64_encode('rspauth=wrong')
        )));
    }

    public function testLoginStopsWhenServerFailsScramVerification()
    {
        $this->assertLoginStops($this->createConnection('SCRAM-SHA-1', array(
            $this->scramChallenge(),
            '+ ' . base64_encode('v=wrong')
        )));
    }

    private function assertLoginStops(Horde_Imap_Client_Stub_Pop3Connection $connection)
    {
        $client = $this->createClient($connection);

        try {
            $client->login();
            $this->fail('login() must fail.');
        } catch (Horde_Imap_Client_Exception $e) {
            $this->assertSame(
                Horde_Imap_Client_Exception::LOGIN_SERVER_VERIFICATION_FAILED,
                $e->getCode()
            );
        }

        $this->assertFalse($client->hasConnection());
        // The last line answers the challenge, a login with USER doesn't follow.
        $this->assertCount(3, $connection->written);
    }

    private function digestMd5Challenge()
    {
        return '+ ' . base64_encode('realm="realm",nonce="nonce",qop="auth",algorithm=md5-sess');
    }

    private function scramChallenge()
    {
        return function (array $written) {
            $nonce = substr(strrchr(base64_decode(substr($written[1], 17)), '='), 1);
            return '+ ' . base64_encode('r=' . $nonce . 'server,s=' . base64_encode('salt') . ',i=1');
        };
    }

    private function createConnection($mechanism, array $responses)
    {
        return new Horde_Imap_Client_Stub_Pop3Connection(array_merge(
            array('+OK', 'SASL ' . $mechanism, 'UIDL', '.'),
            $responses
        ));
    }

    private function createClient(Horde_Imap_Client_Stub_Pop3Connection $connection)
    {
        $client = new class(array(
            'hostspec' => 'pop.example.com',
            'password' => self::PASSWORD,
            'secure' => false,
            'username' => self::USERNAME
        )) extends Horde_Imap_Client_Socket_Pop3 {
            public function setConnection(Horde_Imap_Client_Stub_Pop3Connection $connection)
            {
                $this->_connection = $connection;
            }

            public function hasConnection()
            {
                return !is_null($this->_connection);
            }
        };
        $client->setConnection($connection);
        return $client;
    }
}
