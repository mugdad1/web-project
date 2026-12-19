# Static HTML/CSS/JS pages (M1–M3)

Standalone static mockup of the project, kept separate from the PHP app in
`../code/`. These are the original HTML, CSS and JavaScript layers — they use
browser demo data (`localStorage`) and do not connect to the database.

## View them

Open `index.html` directly in a browser, or serve this folder:

```bash
python3 -m http.server 8090 -d static
# → http://127.0.0.1:8090/
```

Pages: `index.html`, `signup.html`, `signin.html`, `home.html`,
`dashboard.html`, `profile.html`, `edit-profile.html`, `settings.html`,
`new-task.html`, `new-team.html`, `chat.html`, `task-details.html`.
`layout.html` is the shared reference skeleton.

Assets: `css/style.css`, `js/app.js`.

The live application is the PHP version in `../code/`.
