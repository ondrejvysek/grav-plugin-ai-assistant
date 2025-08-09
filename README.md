# AI Assistant Plugin for Grav CMS

The **AI Assistant** plugin adds AI-powered content utilities directly into the Grav Admin Panel.  
It integrates with **OpenAI** to generate SEO descriptions, keywords, reading time estimates, and lead paragraphs for articles — all with a single click.

> Designed for content creators, editors, and SEO specialists who want to speed up content optimization without leaving the Grav Admin interface.

---

## ✨ Features

- **Generate SEO Description** — Creates a concise meta description (140–160 characters).
- **Generate SEO Keywords** — Produces 5+ relevant SEO keywords, one per line.
- **Generate Reading Time** — Calculates estimated reading time based on article content.
- **Generate Lead Paragraphs** — Creates 3 variants of an engaging lead paragraph (intro) based on your article.
- **Customizable System Instructions** — Control AI behavior and tone via plugin settings.
- **Debug Mode** — View raw debug logs in admin and write them to Grav logs.
- **No Page Reload Required** — All actions run via AJAX inside the admin UI.

---

## 📦 Installation

1. Copy the plugin folder to: `user/plugins/ai-assistant`
2. Ensure the folder is named exactly: `ai-assistant`
3. Enable the plugin in **Grav Admin** under: Plugins → AI Assistant


---

## ⚙️ Configuration

You can configure the plugin via the **Admin Panel**

## ⚙️ Configuration Fields

- **OpenAI API Key** — Required to call OpenAI endpoints.
- **Model** — Any chat-capable model (`gpt-4o-mini`, `gpt-5-chat-latest`, etc.).
- **Prompt – System Instructions** — Persona and tone used for all AI calls.
- **Prompt – Instructions** — The task instructions for generating  paragraphs.
- **Debug Mode** — Enables extra logs in admin and Grav’s `grav.log`.

---

## 🖥️ Usage

1. Open a page in **Grav Admin**.
2. In the **AI Assistant** section (under the content editor), click any of the following:
   - **Description** — Fills all `description` fields in page headers.
   - **Keywords** — Fills all `keywords` fields in page headers. (Does not generate keywords directly, Aura plugin is required).
   - **Reading Time** — Calculates and fills `reading_time` in metadata.
   - **Lead** — Prepends generated lead paragraphs to the article content. (Does not render html directly, bootstrap-formatter is required).

2. **Enable the AI Assistant buttons in your blueprint**

   Add the following field definition to the page blueprint where you want the buttons to appear (e.g., in `blueprints/default.yaml`):

   ```yaml
   form:
     fields:
       tabs:
         type: tabs
         active: 1
         fields:
           content:
             type: tab
             title: Content
             fields:
               ai_assistant:
                 type: ai-assistant
                 label: AI Assistant```

4. Watch the status indicator:
   - `Working...` — Request in progress.
   - `Finished` — Successfully completed.
   - `Failed` — An error occurred (check browser console or enable Debug Mode).

---

## 🐞 Debug Mode

Enable **Debug** in plugin settings to:

- Show a debug panel under the AI Assistant buttons.
- Log detailed request/response info to Grav logs.
- See OpenAI payloads, timing, and returned data.

---

## 📜 License

MIT

---

## 📌 Notes

- The plugin does **not** store your OpenAI API key anywhere except in your Grav configuration file.
- OpenAI API usage may incur costs; monitor your API usage in the [OpenAI dashboard](https://platform.openai.com/).
- For best results, adjust **System Instructions** and **Lead Instructions** to match your brand tone and target audience.
