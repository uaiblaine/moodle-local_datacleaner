# Saved row labels are unescaped.
my $from = q~                $grouplabel = s($plugin . ' | ' . $configname);~;
my $to = q~                $grouplabel = $plugin . ' | ' . $configname;~;
s/\Q$from\E/$to/s;
