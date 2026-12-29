<?php
/**
 * Tests for server responses that arrive after a read timeout, and for
 * commands that are abandoned after 'read_timeout'.
 *
 * @author     David Dreschner
 * @category   Horde
 * @license    http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package    Imap_Client
 * @subpackage UnitTests
 */

class Horde_Imap_Client_SocketReadTimeoutTest extends \PHPUnit\Framework\TestCase
{
    /* CRAM-MD5 exchange from RFC 2195 [2]. */
    const CRAM_USERNAME = 'tim';
    const CRAM_PASSWORD = 'tanstaaftanstaaf';
    const CRAM_CHALLENGE = 'PDE4OTYuNjk3MTcwOTUyQHBvc3RvZmZpY2UucmVzdG9uLm1jaS5uZXQ+';
    const CRAM_RESPONSE = 'dGltIGI5MTNhNjAyYzdlZGE3YTQ5NWI0ZTZlNzMzNGQzODkw';

    public function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/Stub/Connection.php';
        require_once __DIR__ . '/Stub/Socket.php';
    }

    /**
     * Servers like Dovecot delay their answers after failed logins. A
     * continuation request that arrives after a read timeout must still be
     * answered, or the client sends its next command while the server waits
     * for the continuation data.
     */
    public function testLateResponsesAreProcessed()
    {
        $connection = new Horde_Imap_Client_Stub_Connection(array(
            Horde_Imap_Client_Stub_Connection::READ_TIMEOUT,
            Horde_Imap_Client_Stub_Connection::READ_TIMEOUT,
            '+ ' . self::CRAM_CHALLENGE,
            Horde_Imap_Client_Stub_Connection::READ_TIMEOUT,
            '1 NO [AUTHENTICATIONFAILED] Authentication failed.',
        ));
        $socket = $this->createSocket($connection, 120);

        try {
            $socket->tryLogin('CRAM-MD5');
            $this->fail('tryLogin() must throw the NO response.');
        } catch (Horde_Imap_Client_Exception $e) {
            $this->assertInstanceOf(Horde_Imap_Client_Exception_ServerResponse::class, $e);
        }

        $this->assertSame(
            array('1 AUTHENTICATE CRAM-MD5', self::CRAM_RESPONSE),
            $connection->written
        );
    }

    public function testContinuationWaitDropsConnectionAfterReadTimeout()
    {
        $connection = new Horde_Imap_Client_Stub_Connection(array(
            Horde_Imap_Client_Stub_Connection::READ_TIMEOUT,
        ));
        $socket = $this->createSocket($connection, 0);

        $this->assertReadTimeout(function () use ($socket) {
            $socket->tryLogin('CRAM-MD5');
        });

        $this->assertFalse($socket->hasConnection());
    }

    public function testTaggedResponseWaitDropsConnectionAfterReadTimeout()
    {
        $connection = new Horde_Imap_Client_Stub_Connection(array(
            '+ ' . self::CRAM_CHALLENGE,
            Horde_Imap_Client_Stub_Connection::READ_TIMEOUT,
        ));
        $socket = $this->createSocket($connection, 0);

        $this->assertReadTimeout(function () use ($socket) {
            $socket->tryLogin('CRAM-MD5');
        });

        $this->assertFalse($socket->hasConnection());
    }

    /**
     * @dataProvider unconfirmedLoginProvider
     */
    public function testLoginStopsWhenServerDoesNotConfirmDigestMd5($response, $code)
    {
        $connection = new Horde_Imap_Client_Stub_Connection(array(
            '* CAPABILITY IMAP4rev1 AUTH=DIGEST-MD5 AUTH=PLAIN',
            '1 OK CAPABILITY completed.',
            '+ ' . base64_encode('nonce="nonce",algorithm=md5-sess'),
            $response,
        ));

        $socket = $this->createSocket($connection, 0);

        try {
            $socket->login();
            $this->fail('login() must fail.');
        } catch (Horde_Imap_Client_Exception $e) {
            $this->assertSame($code, $e->getCode());
        }

        $this->assertFalse($socket->hasConnection());
        // The last line answers the challenge, no other mechanism follows.
        $this->assertCount(3, $connection->written);
        $this->assertSame('2 AUTHENTICATE DIGEST-MD5', $connection->written[1]);
    }

    public function unconfirmedLoginProvider()
    {
        return array(
            array(
                '+ ' . base64_encode('rspauth=wrong'),
                Horde_Imap_Client_Exception::LOGIN_SERVER_VERIFICATION_FAILED
            ),
            array(
                '2 OK Logged in.',
                Horde_Imap_Client_Exception::SERVER_READERROR
            )
        );
    }

    /**
     * Without this, the next mechanism's command goes into the abandoned
     * AUTHENTICATE as continuation data, or to a dropped connection.
     */
    public function testLoginStopsTryingMechanismsWhenConnectionWasDropped()
    {
        $connection = new Horde_Imap_Client_Stub_Connection(array(
            '* CAPABILITY IMAP4rev1 AUTH=CRAM-MD5',
            '1 OK CAPABILITY completed.',
            Horde_Imap_Client_Stub_Connection::READ_TIMEOUT,
        ));
        $socket = $this->createSocket($connection, 0);

        $this->assertReadTimeout(function () use ($socket) {
            $socket->loginWithAvailableMechanisms();
        });

        $this->assertSame(
            array('1 CAPABILITY', '2 AUTHENTICATE CRAM-MD5'),
            $connection->written
        );
    }

    /**
     * @dataProvider refusedLoginProvider
     */
    public function testLoginReportsWrongPasswordWhenConnectionWasDroppedLater($response)
    {
        $socket = $this->createSocket(new Horde_Imap_Client_Stub_Connection(array(
            '* CAPABILITY IMAP4rev1 AUTH=CRAM-MD5',
            '1 OK CAPABILITY completed.',
            '2 ' . $response,
            Horde_Imap_Client_Stub_Connection::READ_TIMEOUT,
        )), 0);

        $this->expectException(Horde_Imap_Client_Exception::class);
        $this->expectExceptionCode(Horde_Imap_Client_Exception::LOGIN_AUTHENTICATIONFAILED);
        $socket->login();
    }

    public function refusedLoginProvider()
    {
        return array(
            array('NO [AUTHENTICATIONFAILED] Authentication failed.'),
            array('NO Login failed.'),
        );
    }

    public function testLoginReportsFailedServerVerification()
    {
        $connection = new Horde_Imap_Client_Stub_Connection(array(
            '* CAPABILITY IMAP4rev1 AUTH=XOAUTH2 AUTH=SCRAM-SHA-1 AUTH=CRAM-MD5',
            '1 OK CAPABILITY completed.',
            '+ ',
            '2 NO Login failed.',
            '+ ',
            '+ ' . base64_encode('r=nonce,s=c2FsdA==,i=1'),
            '+ ' . base64_encode('v=signature'),
        ));
        $socket = $this->createSocket($connection, 0);
        $socket->setParam('xoauth2_token', 'token');

        $this->expectException(Horde_Imap_Client_Exception::class);
        $this->expectExceptionCode(Horde_Imap_Client_Exception::LOGIN_SERVER_VERIFICATION_FAILED);
        $socket->login();
    }

    /**
     * A repeated login first uses the mechanism of the last one, then it tries
     * all of them. If the first attempt is refused, the error of the second one
     * must still be reported.
     *
     * @dataProvider secondAttemptProvider
     */
    public function testRepeatedLoginReportsErrorOfSecondAttempt($mechanism, $responses, $code)
    {
        $socket = $this->createSocket(new Horde_Imap_Client_Stub_Connection(array(
            '* CAPABILITY IMAP4rev1',
            '1 OK CAPABILITY completed.',
            '2 OK [CAPABILITY IMAP4rev1] Logged in.',
        )), 0);
        $socket->login();
        $socket->logout();

        $socket->setConnection(new Horde_Imap_Client_Stub_Connection(array_merge(array(
            '3 NO Login failed.',
            '* CAPABILITY IMAP4rev1 AUTH=' . $mechanism,
            '4 OK CAPABILITY completed.',
        ), $responses)));

        $this->expectException(Horde_Imap_Client_Exception::class);
        $this->expectExceptionCode($code);
        $socket->login();
    }

    public function secondAttemptProvider()
    {
        return array(
            array(
                'SCRAM-SHA-1',
                array(
                    '+ ',
                    '+ ' . base64_encode('r=nonce,s=c2FsdA==,i=1'),
                    '+ ' . base64_encode('v=signature'),
                ),
                Horde_Imap_Client_Exception::LOGIN_SERVER_VERIFICATION_FAILED
            ),
            array(
                'CRAM-MD5',
                array('5 OK Logged in.'),
                Horde_Imap_Client_Exception::SERVER_READERROR
            )
        );
    }

    public function testRepeatedLoginUsesNewConnectionWhenConnectionWasDropped()
    {
        $connection = new Horde_Imap_Client_Stub_Connection(array(
            '* CAPABILITY IMAP4rev1',
            '4 OK CAPABILITY completed.',
            '5 OK [CAPABILITY IMAP4rev1] Logged in.',
        ));

        $this->loginAgainAfterReadTimeout($connection);

        $this->assertSame(
            array('4 CAPABILITY', '5 LOGIN tim tanstaaftanstaaf'),
            $connection->written
        );
    }

    /**
     * @dataProvider refusedLoginProvider
     */
    public function testRepeatedLoginReportsWrongPasswordOnNewConnection($response)
    {
        $this->expectException(Horde_Imap_Client_Exception::class);
        $this->expectExceptionCode(Horde_Imap_Client_Exception::LOGIN_AUTHENTICATIONFAILED);
        $this->loginAgainAfterReadTimeout(new Horde_Imap_Client_Stub_Connection(array(
            '* CAPABILITY IMAP4rev1',
            '4 OK CAPABILITY completed.',
            '5 ' . $response,
        )));
    }

    public function testRepeatedLoginStopsWhenServerEndsItTooEarly()
    {
        $socket = $this->createSocket(new Horde_Imap_Client_Stub_Connection(array(
            '* CAPABILITY IMAP4rev1 AUTH=CRAM-MD5',
            '1 OK CAPABILITY completed.',
            '+ ' . self::CRAM_CHALLENGE,
            '2 OK [CAPABILITY IMAP4rev1 AUTH=CRAM-MD5] Logged in.',
        )), 0);
        $socket->login();
        $socket->logout();

        $socket->setConnection(new Horde_Imap_Client_Stub_Connection(array(
            '3 OK Logged in.',
        )));
        $socket->nextConnection = new Horde_Imap_Client_Stub_Connection(array());

        try {
            $socket->login();
            $this->fail('login() must fail.');
        } catch (Horde_Imap_Client_Exception $e) {
            $this->assertSame(Horde_Imap_Client_Exception::SERVER_READERROR, $e->getCode());
        }

        $this->assertSame(array(), $socket->nextConnection->written);
    }

    public function testSearchIsNotRepeatedWhenConnectionWasDropped()
    {
        $connection = new Horde_Imap_Client_Stub_Connection(array(
            '* CAPABILITY IMAP4rev1 ESEARCH',
            '1 OK CAPABILITY completed.',
            '2 OK [CAPABILITY IMAP4rev1 ESEARCH] Logged in.',
            '* 1 EXISTS',
            '3 OK [READ-ONLY] EXAMINE completed.',
            Horde_Imap_Client_Stub_Connection::READ_TIMEOUT,
        ));
        $socket = $this->createSocket($connection, 0);
        $query = new Horde_Imap_Client_Search_Query();
        $query->charset('UTF-8', false);
        $query->text('été', false);

        $this->assertReadTimeout(function () use ($socket, $query) {
            $socket->search('INBOX', $query);
        });
        $this->assertSame('4 UID SEARCH RETURN (ALL COUNT) CHARSET UTF-8 TEXT {5}', end($connection->written));
    }

    public function testSearchTriesNoOtherCharsetWhenConnectionWasDropped()
    {
        $connection = new Horde_Imap_Client_Stub_Connection(array(
            '* CAPABILITY IMAP4rev1',
            '1 OK CAPABILITY completed.',
            '2 OK [CAPABILITY IMAP4rev1] Logged in.',
            '* 1 EXISTS',
            '3 OK [READ-ONLY] EXAMINE completed.',
            '4 NO [BADCHARSET (ISO-8859-1 ISO-8859-15)] Unknown charset.',
            Horde_Imap_Client_Stub_Connection::READ_TIMEOUT,
        ));
        $socket = $this->createSocket($connection, 0);
        $query = new Horde_Imap_Client_Search_Query();
        $query->charset('UTF-8', false);
        $query->text('été', false);

        $this->assertReadTimeout(function () use ($socket, $query) {
            $socket->search('INBOX', $query);
        });
        $this->assertSame('5 UID SEARCH CHARSET ISO-8859-1 TEXT {3}', end($connection->written));
    }

    public function testNewConnectionTreatsByeAsDisconnect()
    {
        $socket = $this->createSocket(
            new Horde_Imap_Client_Stub_Connection(array(
                '+ ' . self::CRAM_CHALLENGE,
                Horde_Imap_Client_Stub_Connection::READ_TIMEOUT,
            )),
            0
        );
        $this->assertReadTimeout(function () use ($socket) {
            $socket->tryLogin('CRAM-MD5');
        });
        $socket->setConnection(new Horde_Imap_Client_Stub_Connection(array(
            '* BYE Idle timeout.',
        )));

        try {
            $socket->tryLogin('CRAM-MD5');
            $this->fail('A BYE response must end the command.');
        } catch (Horde_Imap_Client_Exception $e) {
            $this->assertSame(Horde_Imap_Client_Exception::DISCONNECT, $e->getCode());
        }
    }

    /**
     * Logs in and out, and then again: first on a connection that times out,
     * then on the given one.
     */
    private function loginAgainAfterReadTimeout(Horde_Imap_Client_Stub_Connection $connection)
    {
        $socket = $this->createSocket(new Horde_Imap_Client_Stub_Connection(array(
            '* CAPABILITY IMAP4rev1',
            '1 OK CAPABILITY completed.',
            '2 OK [CAPABILITY IMAP4rev1] Logged in.',
        )), 0);
        $socket->login();
        $socket->logout();

        $socket->setConnection(new Horde_Imap_Client_Stub_Connection(array(
            Horde_Imap_Client_Stub_Connection::READ_TIMEOUT,
        )));
        $socket->nextConnection = $connection;
        $socket->login();
    }

    private function assertReadTimeout(callable $command)
    {
        try {
            $command();
            $this->fail('The command must give up after read_timeout.');
        } catch (Horde_Imap_Client_Exception $e) {
            $this->assertSame(Horde_Imap_Client_Exception::SERVER_READTIMEOUT, $e->getCode());
        }
    }

    private function createSocket(Horde_Imap_Client_Stub_Connection $connection, $readTimeout)
    {
        $socket = new Horde_Imap_Client_Stub_Socket(array(
            'password' => self::CRAM_PASSWORD,
            'username' => self::CRAM_USERNAME,
        ));
        // The constructor drops a 'read_timeout' of 0.
        $socket->setParam('read_timeout', $readTimeout);
        $socket->setConnection($connection);
        return $socket;
    }
}
