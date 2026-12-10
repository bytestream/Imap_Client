<?php
/**
 * POP3 client that uses a given connection, without a server.
 *
 * @author     David Dreschner
 * @category   Horde
 * @license    http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package    Imap_Client
 * @subpackage UnitTests
 */

class Horde_Imap_Client_Stub_Pop3 extends Horde_Imap_Client_Socket_Pop3
{
    /**
     * Creates a logged-in client that has deleted message 1.
     */
    public static function createWithDeletion(Horde_Imap_Client_Socket_Connection_Pop3 $connection)
    {
        $pop3 = new self(array(
            'password' => 'pass',
            'username' => 'user',
        ));
        $pop3->_connection = $connection;
        $pop3->_isAuthenticated = true;
        $pop3->store('INBOX', array(
            'add' => array(Horde_Imap_Client::FLAG_DELETED),
            'ids' => new Horde_Imap_Client_Ids(1, true),
        ));

        return $pop3;
    }
}
