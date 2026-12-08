<?php
    /*
     * @copyright Copyright (c) DNS Africa 2023
     * @author  David Peall <david@dns.business>
     */
    namespace WHMCS\Module\Registrar\gateway_srs;

    use Throwable;

    class RestAPIException extends \Exception
    {
        /** @var array|null stores the output array from the API even though a error is retuned there can be helpful
         * information int the contents.
         */
        protected $api_output;

        public function __construct($message, $code = 0, ?array $output = null, ?Throwable $previous = null)
        {
            /** @var output set from constructor values*/
            $this->api_output = $output;

            /** call the parent constructor */
            parent::__construct($message, (int) $code, $previous);
        }

        /** @var bool the request may have reached the registry but no response arrived (timeout, dropped connection) */
        private bool $noResponse = false;

        /** @var string|null why no HTTP response arrived (see transportCause()); null when the API answered */
        private ?string $transportCause = null;

        public static function noResponse(string $message): self
        {
            $e = new self($message);
            $e->noResponse = true;
            return $e;
        }

        /**
         * No HTTP response arrived. $cause is a short category for logs and alerts: dns, refused, tls,
         * connect_timeout, timeout, dropped or network. $sent is false when the connection was never established,
         * so the registry cannot have received the request and repeating it is safe.
         */
        public static function transport(string $message, string $cause, bool $sent): self
        {
            $e = new self($message);
            $e->noResponse = $sent;
            $e->transportCause = $cause;
            return $e;
        }

        /** @var bool this account's view of the domain was not found, and the registry names another sponsoring registrar */
        private bool $heldElsewhere = false;

        /**
         * This account's domain view answered 404 and the registry names another registrar as the domain's sponsor:
         * the domain was transferred away (or moved to another account), not lost. Keeps the 404 as its code.
         */
        public static function heldElsewhere(string $domain, ?Throwable $previous = null): self
        {
            $e = new self('The registry shows ' . $domain . ' with another registrar, so this Gateway SRS account can no longer'
                . ' manage it. If it was transferred away, set its status to Transferred Away in WHMCS, or let the domain sync set it.',
                404, null, $previous);
            $e->heldElsewhere = true;
            return $e;
        }

        /** True when the registry names another registrar as the sponsor of a domain this account cannot see. */
        public function isHeldElsewhere(): bool
        {
            return $this->heldElsewhere;
        }

        /** The API answered 2xx but without the registry's confirmation, so the command may or may not have run. */
        public static function unconfirmed(string $message): self
        {
            $e = new self($message);
            $e->noResponse = true;
            return $e;
        }

        /** Why the API could not be reached, or null when an HTTP response arrived. */
        public function transportCause(): ?string
        {
            return $this->transportCause;
        }

        /**
         * True when the registry may have carried out the request although it failed here: no response arrived, or
         * the server failed (HTTP 5xx, which registry-api returns for EPP 2400/2500 "Command failed").
         */
        public function outcomeUnknown(): bool
        {
            return $this->noResponse || $this->getCode() >= 500;
        }

        /** registry-api's server transaction ID for this failure, when it sent a well-formed one. */
        public function svtrid(): ?string
        {
            return self::transactionId($this->api_output ?? []);
        }

        public static function transactionId(array $output): ?string
        {
            $id = $output['svtrid'] ?? null;
            return is_string($id) && preg_match('/^[A-Za-z0-9._:-]{1,64}$/D', $id) ? $id : null;
        }

        /**
         * Return the contents of the api output
         * @return array|null
         */
        public function get_api_output(): ?array
        {
            return $this->api_output;
        }
    }
