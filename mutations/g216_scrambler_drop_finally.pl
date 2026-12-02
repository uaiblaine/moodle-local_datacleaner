# A failed scramble leaves its temporary tables behind.
my $from = q~        try {
            $this->create_temporary_tables();
            $this->scramble();
        } finally {
            $this->drop_temporary_tables();
        }~;
my $to = q~        $this->create_temporary_tables();
        $this->scramble();
        $this->drop_temporary_tables();~;
s/\Q$from\E/$to/s;
