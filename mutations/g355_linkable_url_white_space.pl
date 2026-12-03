# A URL holding white space or a control character is printed as a link.
my $from = q~return $url !== null && preg_match('/[\x00-\x20\x7f]/', $url) === 0 && self::normalise_url($url) !== null;~;
my $to = q~return $url !== null && self::normalise_url($url) !== null;~;
s/\Q$from\E/$to/s;
