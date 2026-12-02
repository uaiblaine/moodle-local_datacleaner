# The setting writes the core config itself.
my $from = q~        return lib::set_original_wwwroot((string) $data);~;
my $to = q~        set_config('original_wwwroot', base64_encode($data));
        return '';~;
s/\Q$from\E/$to/s;
