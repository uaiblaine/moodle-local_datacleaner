# The admin tree loop of the search does not hide a forced value.
my $from = q~$forcedpassword = self::is_forced_hidden(
                    $record->name,~;
my $to = q~$forcedpassword = false && self::is_forced_hidden(
                    $record->name,~;
s/\Q$from\E/$to/s;
