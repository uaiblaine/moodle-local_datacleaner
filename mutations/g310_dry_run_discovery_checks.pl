# A dry run of the discovery checks the references: it deletes old orphans and records references.
my $from = q~                    if (self::$options['dryrun']) {
                        self::$numcascadedeletes++;
                    } else {~;
my $to = q~                    if (false) {
                        self::$numcascadedeletes++;
                    } else {~;
s/\Q$from\E/$to/s;
