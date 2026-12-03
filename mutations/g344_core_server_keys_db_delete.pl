# The key rows are deleted behind the config cache: the same process reads the old key back.
my $from = q~                unset_config($name);~;
my $to = q~                $DB->delete_records('config', ['name' => $name]);~;
s/\Q$from\E/$to/s;
