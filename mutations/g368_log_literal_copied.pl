# A single-quoted literal handed to the log as it is gets printed.
my $from = q~                } else if ($kind === self::SQL_LITERAL && $closed) {
                    $copy .= "'" . self::LOG_HIDDEN . "'";
                } else if~;
my $to = q~                } else if~;
s/\Q$from\E/$to/s;
