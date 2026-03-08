<?php
/**
 * Email Validation and Disposable Email Detection
 * 
 * Provides comprehensive email validation including:
 * - Format validation
 * - Disposable/temporary email detection
 * - MX record verification
 * - Common typo detection
 */

require_once __DIR__ . '/logging.inc.php';

class EmailValidator {
    
    /**
     * List of known disposable email domains
     * This list should be regularly updated from sources like:
     * - https://github.com/martenson/disposable-email-domains
     * - https://www.npmjs.com/package/disposable-email-domains
     */
    private static $disposableDomains = [
        // Popular temporary email services
        '10minutemail.com', '10minutemail.net', '10minutemail.org',
        'guerrillamail.com', 'guerrillamail.net', 'guerrillamail.org', 'guerrillamail.biz',
        'guerrillamailblock.com', 'sharklasers.com', 'grr.la',
        'mailinator.com', 'mailinator.net', 'mailinator.org', 'mailinator2.com',
        'mailinater.com', 'mailinator2.net', 'sogetthis.com', 'thisisnotmyrealemail.com',
        'tempmail.com', 'tempmail.net', 'tempmail.org', 'temp-mail.org', 'temp-mail.io',
        'throwaway.email', 'throwawaymail.com', 'throwemail.com',
        'yopmail.com', 'yopmail.net', 'yopmail.fr',
        'trashmail.com', 'trashmail.net', 'trashmail.org', 'trashmail.de',
        'dispostable.com', 'disposemail.com', 'disposableemailaddresses.com',
        'mintemail.com', 'mytemp.email', 'tempemail.net',
        'fakeinbox.com', 'fakeinformation.com', 'fastmail.fm',
        'getairmail.com', 'getnada.com', 'gustr.com',
        'harakirimail.com', 'hotpop.com', 'ihateyoualot.info',
        'jetable.com', 'jetable.net', 'jetable.org',
        'kasmail.com', 'keemail.me', 'killmail.com',
        'letthemeatspam.com', 'lhsdv.com', 'litedrop.com',
        'luv2.us', 'mailcatch.com', 'maildrop.cc',
        'mailexpire.com', 'mailforspam.com', 'mailfreeonline.com',
        'mailguard.me', 'mailimate.com', 'mailin8r.com',
        'mailismagic.com', 'mailme.lv', 'mailmetrash.com',
        'mailmoat.com', 'mailnator.com', 'mailnesia.com',
        'mailnull.com', 'mailscrap.com', 'mailshell.com',
        'mailsiphon.com', 'mailslite.com', 'mailtemp.info',
        'mailtothis.com', 'mailzilla.com', 'mailzilla.org',
        'mbx.cc', 'meinspamschutz.de', 'meltmail.com',
        'messagebeamer.de', 'mezimages.net', 'mintemail.com',
        'mjukglass.nu', 'mobi.web.id', 'moburl.com',
        'moncourrier.fr.nf', 'monemail.fr.nf', 'monmail.fr.nf',
        'monumentmail.com', 'mt2009.com', 'mt2014.com',
        'mypartyclip.de', 'myphantomemail.com', 'myspaceinc.com',
        'myspaceinc.net', 'myspaceinc.org', 'myspacepimpedup.com',
        'myspamless.com', 'mytempemail.com', 'mythrashmail.com',
        'mytrashmail.com', 'nabuma.com', 'neomailbox.com',
        'nepwk.com', 'nervmich.net', 'nervtmich.net',
        'netmails.com', 'netmails.net', 'netzidiot.de',
        'neverbox.com', 'no-spam.ws', 'nobulk.com',
        'noclickemail.com', 'nogmailspam.info', 'nomail.xl.cx',
        'nomail2me.com', 'nomorespamemails.com', 'nospam.ze.tc',
        'nospam4.us', 'nospamfor.us', 'nospamthanks.info',
        'notmailinator.com', 'notsharingmy.info', 'nowhere.org',
        'nowmymail.com', 'nurfuerspam.de', 'nus.edu.sg',
        'objectmail.com', 'obobbo.com', 'odaymail.com',
        'odnorazovoe.ru', 'one-time.email', 'oneoffemail.com',
        'onewaymail.com', 'oopi.org', 'opayq.com',
        'ordinaryamerican.net', 'otherinbox.com', 'ourklips.com',
        'outlawspam.com', 'ovpn.to', 'owlpic.com',
        'pancakemail.com', 'paplease.com', 'pcusers.otherinbox.com',
        'pepbot.com', 'pfui.ru', 'pimpedupmyspace.com',
        'pjjkp.com', 'plexolan.de', 'poczta.onet.pl',
        'polarkingxx.com', 'politikerclub.de', 'poofy.org',
        'pookmail.com', 'privacy.net', 'privatdemail.net',
        'privy-mail.com', 'privymail.de', 'proxymail.eu',
        'prtnx.com', 'putthisinyourspamdatabase.com', 'pwrby.com',
        'qq.com', 'quickinbox.com', 'quickmail.nl',
        'quotezart.com', 'rcpt.at', 'reallymymail.com',
        'realtyalerts.ca', 'recode.me', 'recursor.net',
        'regbypass.com', 'regbypass.comsafe-mail.net', 'rejectmail.com',
        'reliable-mail.com', 'remail.cf', 'remail.ga',
        'rhyta.com', 'rklips.com', 'rmqkr.net',
        'royal.net', 'rppkn.com', 'rtrtr.com',
        's0ny.net', 'safe-mail.net', 'safersignup.de',
        'safetymail.info', 'safetypost.de', 'sandelf.de',
        'saynotospams.com', 'scatmail.com', 'schafmail.de',
        'selfdestructingmail.com', 'selfdestructingmail.org', 'sendspamhere.com',
        'sharedmailbox.org', 'sharklasers.com', 'shieldedmail.com',
        'shiftmail.com', 'shitmail.me', 'shitmail.org',
        'shitware.nl', 'shortmail.net', 'sibmail.com',
        'sinnlos-mail.de', 'siteposter.net', 'skeefmail.com',
        'slaskpost.se', 'slopsbox.com', 'slushmail.com',
        'smashmail.de', 'smellfear.com', 'snakemail.com',
        'sneakemail.com', 'snkmail.com', 'sofimail.com',
        'sofort-mail.de', 'softpls.asia', 'sogetthis.com',
        'solvemail.info', 'soodonims.com', 'spam.la',
        'spam.su', 'spam4.me', 'spamail.de',
        'spamarrest.com', 'spamavert.com', 'spambob.com',
        'spambob.net', 'spambob.org', 'spambog.com',
        'spambog.de', 'spambog.net', 'spambog.ru',
        'spambox.info', 'spambox.irishspringrealty.com', 'spambox.us',
        'spamcannon.com', 'spamcannon.net', 'spamcero.com',
        'spamcon.org', 'spamcorptastic.com', 'spamcowboy.com',
        'spamcowboy.net', 'spamcowboy.org', 'spamday.com',
        'spamdecoy.net', 'spamex.com', 'spamfighter.cf',
        'spamfighter.ga', 'spamfighter.ml', 'spamfree.eu',
        'spamfree24.com', 'spamfree24.de', 'spamfree24.eu'
    ];
    
    /**
     * Common email domain typos and their corrections
     */
    private static $commonTypos = [
        'gmial.com' => 'gmail.com',
        'gmai.com' => 'gmail.com',
        'gmil.com' => 'gmail.com',
        'gmal.com' => 'gmail.com',
        'gmali.com' => 'gmail.com',
        'gmail.co' => 'gmail.com',
        'gamil.com' => 'gmail.com',
        'gmaill.com' => 'gmail.com',
        'gmailcom' => 'gmail.com',
        'yahooo.com' => 'yahoo.com',
        'yaho.com' => 'yahoo.com',
        'yahou.com' => 'yahoo.com',
        'yahoo.co' => 'yahoo.com',
        'yah00.com' => 'yahoo.com',
        'yahoocom' => 'yahoo.com',
        'hotmial.com' => 'hotmail.com',
        'hotmai.com' => 'hotmail.com',
        'hotmal.com' => 'hotmail.com',
        'hotmil.com' => 'hotmail.com',
        'hotmall.com' => 'hotmail.com',
        'hotmailcom' => 'hotmail.com',
        'outlok.com' => 'outlook.com',
        'outloo.com' => 'outlook.com',
        'outlookcom' => 'outlook.com'
    ];
    
    /**
     * Validate email address with comprehensive checks
     * 
     * @param string $email Email address to validate
     * @param array $options Validation options (check_mx, check_disposable, suggest_corrections)
     * @return array Validation result with status and details
     */
    public static function validate(string $email, array $options = []): array {
        $options = array_merge([
            'check_mx' => true,
            'check_disposable' => true,
            'suggest_corrections' => true
        ], $options);
        
        $result = [
            'valid' => false,
            'email' => $email,
            'normalized' => '',
            'errors' => [],
            'warnings' => [],
            'suggestions' => []
        ];
        
        // Basic cleanup
        $email = trim(strtolower($email));
        $result['normalized'] = $email;
        
        // Step 1: Basic format validation
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $result['errors'][] = 'Invalid email format';
            
            // Check for common formatting issues
            if (strpos($email, ' ') !== false) {
                $result['errors'][] = 'Email contains spaces';
            }
            if (substr_count($email, '@') !== 1) {
                $result['errors'][] = 'Email must contain exactly one @ symbol';
            }
            
            return $result;
        }
        
        // Extract domain
        $domain = substr(strrchr($email, "@"), 1);
        
        // Step 2: Check for typos and suggest corrections
        if ($options['suggest_corrections'] && isset(self::$commonTypos[$domain])) {
            $correctDomain = self::$commonTypos[$domain];
            $localPart = substr($email, 0, strrpos($email, '@'));
            $result['suggestions'][] = [
                'type' => 'typo',
                'message' => "Did you mean {$localPart}@{$correctDomain}?",
                'suggested_email' => "{$localPart}@{$correctDomain}"
            ];
            $result['warnings'][] = "Possible typo in domain: {$domain}";
        }
        
        // Step 3: Check for disposable email
        if ($options['check_disposable'] && self::isDisposable($email)) {
            $result['errors'][] = 'Disposable/temporary email addresses are not allowed';
            $result['is_disposable'] = true;
            
            flog(LEVEL_WARNING, "Disposable email blocked: $email", 'security');
            
            return $result;
        }
        
        // Step 4: MX record verification
        if ($options['check_mx'] && !self::verifyMX($domain)) {
            $result['warnings'][] = "Domain {$domain} does not have valid MX records";
            $result['mx_valid'] = false;
        } else {
            $result['mx_valid'] = true;
        }
        
        // Step 5: Additional checks
        // Check for suspicious patterns
        if (preg_match('/^[0-9]+@/', $email)) {
            $result['warnings'][] = 'Email starts with numbers only (possibly auto-generated)';
        }
        
        if (strlen($email) > 254) {
            $result['errors'][] = 'Email address too long (max 254 characters)';
            return $result;
        }
        
        $localPart = substr($email, 0, strrpos($email, '@'));
        if (strlen($localPart) > 64) {
            $result['errors'][] = 'Local part too long (max 64 characters before @)';
            return $result;
        }
        
        // If no errors, email is valid
        if (empty($result['errors'])) {
            $result['valid'] = true;
        }
        
        return $result;
    }
    
    /**
     * Check if email domain is disposable/temporary
     * 
     * @param string $email Email address to check
     * @return bool True if disposable
     */
    public static function isDisposable(string $email): bool {
        $domain = strtolower(substr(strrchr($email, "@"), 1));
        
        // Direct domain check
        if (in_array($domain, self::$disposableDomains)) {
            return true;
        }
        
        // Check subdomains (e.g., anything.10minutemail.com)
        $parts = explode('.', $domain);
        if (count($parts) > 2) {
            $parentDomain = implode('.', array_slice($parts, -2));
            if (in_array($parentDomain, self::$disposableDomains)) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Verify MX records for email domain
     * 
     * @param string $domain Domain to check
     * @return bool True if MX records exist
     */
    public static function verifyMX(string $domain): bool {
        // First check if domain exists
        if (!checkdnsrr($domain, 'A') && !checkdnsrr($domain, 'AAAA')) {
            return false;
        }
        
        // Check for MX records
        if (checkdnsrr($domain, 'MX')) {
            return true;
        }
        
        // Some domains use A records for mail without MX
        // This is less reliable but sometimes valid
        return checkdnsrr($domain, 'A');
    }
    
    /**
     * Add domains to the disposable list (for dynamic updates)
     * 
     * @param array $domains Array of domains to add
     */
    public static function addDisposableDomains(array $domains): void {
        self::$disposableDomains = array_unique(array_merge(
            self::$disposableDomains,
            array_map('strtolower', $domains)
        ));
    }
    
    /**
     * Get statistics about email validation
     * 
     * @return array Statistics
     */
    public static function getStats(): array {
        return [
            'disposable_domains_count' => count(self::$disposableDomains),
            'typo_corrections_count' => count(self::$commonTypos)
        ];
    }
    
    /**
     * Sanitize email for safe storage
     * 
     * @param string $email Email to sanitize
     * @return string Sanitized email
     */
    public static function sanitize(string $email): string {
        // Remove any tags or special characters
        $email = filter_var($email, FILTER_SANITIZE_EMAIL);
        
        // Normalize to lowercase
        $email = strtolower(trim($email));
        
        return $email;
    }
}

/**
 * Helper function for quick email validation
 */
function validateEmail(string $email, bool $allowDisposable = false): bool {
    $result = EmailValidator::validate($email, [
        'check_disposable' => !$allowDisposable,
        'check_mx' => true,
        'suggest_corrections' => false
    ]);
    
    return $result['valid'];
}

/**
 * Helper function to check if email is disposable
 */
function isDisposableEmail(string $email): bool {
    return EmailValidator::isDisposable($email);
}
?>