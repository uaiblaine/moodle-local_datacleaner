# The production URLs are compared raw.
my $from = q~        } else if (!lib::same_site($original, $envbar)) {~;
my $to = q~        } else if ($original !== $envbar) {~;
s/\Q$from\E/$to/s;
