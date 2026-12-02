# --force skips every safeguard.
my $from = q~        $reasons = [];
        $wwwroot = $CFG->wwwroot;
~;
my $to = q~        $reasons = [];
        $wwwroot = $CFG->wwwroot;
        if ($force) {
            return [];
        }
~;
s/\Q$from\E/$to/s;
