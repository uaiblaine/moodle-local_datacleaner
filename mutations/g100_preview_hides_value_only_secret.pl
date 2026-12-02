# The preview lists a row matched only by its value even when the value is secret (masked).
my $from = q~                if (secrets::is_secret_setting($record->plugin, $record->name, $record->value)) {
                    continue;
                }~;
my $to = q~~;
s/\Q$from\E/$to/s;
