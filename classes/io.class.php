<?php
/**
 * Created by  : Designburo.nl
 * Project     : DBHomekit
 * Filename    : classes/io.class.php
 * Description : Class handling HomeWizard communications
 * Date        : 02/09/2018
 * Time        : 22:06
 * Source      : https://github.com/Designburo/dbhomekit
 */

namespace db\home;


class io {

	private $email     = "";
	private $pass      = "";
	private $login_url = 'https://cloud.homewizard.com/account/login';
	private $plugs_url = 'https://plug.homewizard.com/plugs';


	public function __construct($user, $pass) {

		$this->email = $user;
		$this->pass = $pass;

	}

	private function getEmail() {
		return $this->email;
	}

	private function getPass() {
		return sha1( $this->pass );
	}

	public function getLoginUrl() {
		return $this->login_url;
	}

	public function getPlugsUrl() {
		return $this->plugs_url;
	}

	public function createResponse( $status, $msg ) {
		$ret = array();
		$ret['status'] = $status;
		$ret['value'] = $msg;
		return $ret;
	}

	// IPs connues de cloud.homewizard.com : le DNS alterne entre deux adresses,
	// et l'une d'elles ne répond plus (connexion vide). On force celle qui fonctionne.
	private $cloud_ips = array('35.189.201.110', '149.210.166.140');

	public function setCurlOptions($url) {
		$ch = curl_init();
		curl_setopt( $ch, CURLOPT_URL, $url );
		curl_setopt( $ch, CURLOPT_RETURNTRANSFER, 1 );
		curl_setopt( $ch, CURLOPT_USERPWD, $this->getEmail() . ":" . $this->getPass() );
		curl_setopt( $ch, CURLOPT_SSL_VERIFYPEER, false );
		curl_setopt( $ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC );

		// Force l'IP qui répond pour cloud.homewizard.com, avec repli sur l'autre
		if ( strpos( $url, 'cloud.homewizard.com' ) !== false ) {
			$resolve = array();
			foreach ( $this->cloud_ips as $ip ) {
				$resolve[] = 'cloud.homewizard.com:443:' . $ip;
			}
			curl_setopt( $ch, CURLOPT_RESOLVE, $resolve );
		}

		return $ch;
	}

	// Comme getLoginToken mais réessaie avec chaque IP connue si la première échoue
	private function execWithFallback($ch, $url) {
		$output = curl_exec( $ch );
		if ( $output !== false ) {
			return $output;
		}
		if ( strpos( $url, 'cloud.homewizard.com' ) === false ) {
			return false;
		}
		foreach ( $this->cloud_ips as $ip ) {
			curl_setopt( $ch, CURLOPT_RESOLVE, array( 'cloud.homewizard.com:443:' . $ip ) );
			$output = curl_exec( $ch );
			if ( $output !== false ) {
				return $output;
			}
		}
		return false;
	}

	public function getLoginToken() {
		$ch     = $this->setCurlOptions( $this->getLoginUrl() );
		$output = $this->execWithFallback( $ch, $this->getLoginUrl() );
		curl_close( $ch );
		if (!$output) {
			return $this->createResponse( false, curl_error( $ch ) );
		}
		$output = json_decode( $output, true );

		if ( $output['status'] === "failed" ) {
			return $this->createResponse( false, "Incorrect HomeWizard credentials. Answer : " . $output['errorMessage'] );
		}
		return $this->createResponse( true, $output['session'] );
	}

	public function setHeaders( $token ) {
		$headers = array(
			"Accept: */*",
			"Content-Type: application/json; charset=utf-8",
			"X-Session-Token: " . $token
		);

		return $headers;
	}

	public function getAllDevices($controller=false) {
		$token = $this->getLoginToken();
		if($token['status']) {
			$token = $token['value'];
		} else return $token;
		$ch      = $this->setCurlOptions( $this->getPlugsUrl() );
		$headers = $this->setHeaders( $token );
		curl_setopt( $ch, CURLOPT_HTTPHEADER, $headers );
		$output = curl_exec( $ch );
		curl_close( $ch );
		if ( ! $output ) {
			$this->createResponse( false, curl_error( $ch ) );
		}
		$all = json_decode( $output, true );
		if($controller) {
			$controller = array();
			$controller['id'] = $all[0]['id'];
			$controller['identifier'] = $all[0]['identifier'];
			$controller['name'] = $all[0]['name'];
			return $this->createResponse( true, $controller );
		}
		$all = $all[0]['devices'];
		return $this->createResponse( true, $all );
	}

	public function getPlugInfo( $token, $smartswitch, $apparaat, $list = false ) {
		$ch      = $this->setCurlOptions( $this->getPlugsUrl() );
		$headers = $this->setHeaders( $token );
		curl_setopt( $ch, CURLOPT_HTTPHEADER, $headers );
		$output = curl_exec( $ch );
		curl_close( $ch );
		if ( ! $output ) {
			$this->createOutput( false, curl_error( $ch ) );
		}
		$output = json_decode( $output, true );
		foreach ( $output as $sp ) {
			if ( $sp['name'] == $smartswitch ) {
				$plug = $sp['id'];
			}
		}
		if ( $list ) {
			return $output['0']['devices'];
		}
		foreach ( $output['0']['devices'] as $sd ) {
			if ( $sd['name'] == $apparaat ) {
				$device = $sd['id'];
			}
		}
		$ret              = array();
		$ret['device_id'] = $device;
		$ret['plug_id']   = $plug;

		return $ret;
	}

	public function doAction( $url, $token, $action  ) {
		$headers = $this->setHeaders($token);
		$data        = array( "action" => $action );
		//$data        = array( "name" => "test" );
		$data_string = json_encode( $data );
		$ch         = curl_init();
		curl_setopt( $ch, CURLOPT_HTTPHEADER, $headers );
		curl_setopt( $ch, CURLOPT_URL, $url );
		curl_setopt( $ch, CURLOPT_POST, 1 );
		curl_setopt( $ch, CURLOPT_CUSTOMREQUEST, "POST" );
		curl_setopt( $ch, CURLOPT_POSTFIELDS, $data_string );
		curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
		curl_setopt( $ch, CURLOPT_SSL_VERIFYPEER, false );
		curl_setopt( $ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC );
		$output = curl_exec( $ch );
		$cinfo   = curl_getinfo( $ch );
		if ( ! $output ) {
			$this->createResponse( false, curl_error( $ch ) );
		}
		curl_close( $ch );
		return $this->createResponse( true, $output );
	}
}
