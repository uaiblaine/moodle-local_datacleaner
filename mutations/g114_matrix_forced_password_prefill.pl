# Off production a forced password prefills the search result in clear.
my $from = q~        if ($forcedpassword && !lib::is_production_site()) {
            return '';
        }~;
my $to = q~~;
s/\Q$from\E/$to/s;
