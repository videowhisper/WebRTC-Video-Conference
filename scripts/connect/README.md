# Bundled Connect source

Regenerate and verify the WordPress edition's streaming-account Connect forms from this directory.

```sh
python3 scripts/connect/bundle.py videowhisper-video-conference --root editions/wordpress
python3 scripts/connect/bundle.py videowhisper-video-conference --root editions/wordpress --check
```

The site administrator starts the optional connection. Account changes and callback replacements require a separate review. Manual streaming setup remains available.
