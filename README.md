# Meeting Transcript and Minutes

Turns meeting recordings into transcripts and draft minutes.

> **Demo version.** All people, organisations' records and accounts in this repository are fictional. Production keys, uploads and logs are not included. The interface is mainly in Bahasa Melayu.

## Overview

The app takes a meeting recording in mixed Malay and English, produces a time-stamped transcript, and drafts the minutes with AI. Audio is extracted from video inside the browser, so the video itself is never uploaded.

## Screenshots

**Time-stamped transcript with speaker labels (fictional meeting)**

![Editable meeting transcript](docs/screenshots/transcript.jpg)

**Meeting details and draft minutes**

![Draft minutes with attendance and agenda](docs/screenshots/minutes.jpg)

## Features

- Audio and video input, with audio extracted in the browser by ffmpeg.wasm
- Recordings split at silent points and transcribed in parts, so an interrupted job can resume
- Editable transcript with speaker labels and click-to-play timestamps
- AI-drafted minutes based on the agenda and attendance, with unclear parts marked for review
- Word and text export

## Tech stack

| Layer | Technology |
|---|---|
| Backend | PHP 8, JSON file storage |
| AI | Groq: Whisper large-v3 and Llama 3.3 70B |
| Browser | JavaScript, ffmpeg.wasm |

## Project structure

```
api/         meeting, transcription and minutes endpoints
assets/      JavaScript, CSS and ffmpeg.wasm
data_demo/   one fictional meeting
lib.php      shared functions and Groq client
```

## Run locally (Windows + XAMPP)

The setup scripts use fixed local paths, so clone into this exact folder:

```bash
git clone <repository-url> C:\xampp\htdocs\zz_minitmesyuarat
```

1. Start **Apache** in the XAMPP Control Panel.
2. Copy `config.example.php` to `config.php`.
3. Open <http://localhost/zz_minitmesyuarat/>. A fictional meeting is ready to view.
4. To transcribe your own recording, add a Groq API key to `config.php`. Audio and transcripts are then sent to Groq.

The local demo has no login. Set `APP_PASSWORD` in `config.php` before hosting it anywhere.

## Author

Muhammad Taufiq bin Rosdan
