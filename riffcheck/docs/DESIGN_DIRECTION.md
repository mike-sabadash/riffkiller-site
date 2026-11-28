# Design direction

- Family of riffkiller.fun: pure black base with soft violet ambient light, Inter (self-hosted) for everything,
  Zen Dots only for the RIFF CHECK wordmark, violet `#9355E5` for actions, lilac `#C4B5FC` for accents, green `#6FDBA6` only for "ok / slots left".
- One bold thing: the hero type ("Play it. Send it. Improve it.", 800 weight, tight tracking, three shades) and the
  annotated waveform — a riff take with three numbered marks and the notes a Riff Check would give. One scan-line animation on load, off with reduced motion.
- Everything else quiet: lists with hairlines, one bordered panel for the steps, one for the order form. No stock photos,
  no fake reviews, no icons. Numbers (01/02/03) only where the content is a real sequence.
- Real photos of Mike appear automatically when `public/media/mike.jpg` exists; a sample review when `public/media/sample.mp4` exists (label it as a sample).
- Mobile first: tested on iPhone 13 emulation; form in 4 steps; buttons ≥ 44 px; works in the Instagram/Facebook in-app browser (no pop-ups, no third-party scripts).
