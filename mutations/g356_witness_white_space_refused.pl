# A witness of production with white space names no site, so the check that reads it passes (the diff read's finding).
my $from = q~        if ($url === null) {
            return null;
        }
        $parts = parse_url(trim($url));~;
my $to = q~        if ($url === null || preg_match('/[\x00-\x20\x7f]/', $url) !== 0) {
            return null;
        }
        $parts = parse_url(trim($url));~;
s/\Q$from\E/$to/s;
