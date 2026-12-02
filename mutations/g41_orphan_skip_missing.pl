# A missing pool is scanned anyway.
my $from = q~                clean::println('Directory not found, skipping: ' . $directory);
                continue;~;
my $to = q~                clean::println('Directory not found, skipping: ' . $directory);~;
s/\Q$from\E/$to/s;
