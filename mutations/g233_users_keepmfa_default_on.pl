# keepkeptusersmfa is on whatever its value.
my $from = q~get_config('cleaner_users', 'keepkeptusersmfa') === '1';~;
my $to = q~get_config('cleaner_users', 'keepkeptusersmfa') !== '';~;
s/\Q$from\E/$to/s;
