<?php
/**
 * IMAP client that logs in again on a new printing connection, without a
 * server. The new connection answers command 2, the client's next command
 * after its first LOGOUT. Returns false like Socket::_login() when imapproxy
 * reuses a connection.
 *
 * @author     David Dreschner
 * @category   Horde
 * @license    http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package    Imap_Client
 * @subpackage UnitTests
 */

class Horde_Imap_Client_Stub_ReconnectingSocket
extends Horde_Imap_Client_Stub_Socket
{
    protected function _login()
    {
        $this->setConnection(new Horde_Imap_Client_Stub_PrintingConnection(
            array('* BYE Logging out', '2 OK Logout completed.'),
            true
        ));
        return false;
    }
}
