# Primes stop at 997 again.
my $from = q~        $candidate = max(2, (int) $number + 1);~;
my $to = q~        if ($number >= 997) {
            throw new \coding_exception('No prime after 997.');
        }
        $candidate = max(2, (int) $number + 1);~;
s/\Q$from\E/$to/s;
