import { useEffect } from 'react'
import { EditorContent, useEditor, useEditorState } from '@tiptap/react'
import StarterKit from '@tiptap/starter-kit'
import Icon from './Icon'

/**
 * Uređivač obogaćenog teksta (TipTap). Dopuštene oznake odgovaraju whitelisti na backendu
 * (HtmlSanitizer) – backend svejedno uvijek sanitizira HTML.
 */
export default function RichTextEditor({ value, onChange, id, invalid }) {
  const editor = useEditor({
    extensions: [
      StarterKit.configure({
        heading: { levels: [2, 3, 4] },
        link: { openOnClick: false, autolink: true, protocols: ['http', 'https', 'mailto'] },
      }),
    ],
    content: value || '',
    onUpdate: ({ editor: e }) => onChange(e.isEmpty ? '' : e.getHTML()),
    editorProps: { attributes: { id, class: 'rte-content', 'aria-invalid': invalid ? 'true' : 'false', 'aria-multiline': 'true', role: 'textbox' } },
  })

  // vanjska promjena sadržaja (npr. učitavanje vijesti)
  // (u StrictModeu TipTap uništi prvu instancu – na uništenom uređivaču getHTML() ruši stranicu)
  useEffect(() => {
    if (editor && !editor.isDestroyed && value !== undefined && value !== editor.getHTML() && !editor.isFocused) {
      editor.commands.setContent(value || '', { emitUpdate: false })
    }
  }, [value, editor])

  const state = useEditorState({
    editor,
    selector: ({ editor: e }) => e ? ({
      bold: e.isActive('bold'), italic: e.isActive('italic'), underline: e.isActive('underline'), strike: e.isActive('strike'),
      h2: e.isActive('heading', { level: 2 }), h3: e.isActive('heading', { level: 3 }),
      bullet: e.isActive('bulletList'), ordered: e.isActive('orderedList'), quote: e.isActive('blockquote'), link: e.isActive('link'),
    }) : {},
  })

  if (!editor) return null

  const setLink = () => {
    const prev = editor.getAttributes('link').href
    const url = window.prompt('Adresa poveznice (https://…)', prev ?? 'https://')
    if (url === null) return
    if (url === '') return editor.chain().focus().unsetLink().run()
    if (!/^(https?:\/\/|mailto:)/i.test(url)) return alert('Dopuštene su samo http(s) i mailto poveznice.')
    editor.chain().focus().extendMarkRange('link').setLink({ href: url }).run()
  }

  const B = ({ on, active, label, children }) => (
    <button type="button" className={`rte-btn ${active ? 'active' : ''}`} onClick={on} aria-label={label} title={label} aria-pressed={!!active}>{children}</button>
  )

  return (
    <div className={`rte ${invalid ? 'invalid' : ''}`}>
      <div className="rte-toolbar" role="toolbar" aria-label="Oblikovanje teksta">
        <B on={() => editor.chain().focus().toggleBold().run()} active={state.bold} label="Podebljano"><b>B</b></B>
        <B on={() => editor.chain().focus().toggleItalic().run()} active={state.italic} label="Kurziv"><i>I</i></B>
        <B on={() => editor.chain().focus().toggleUnderline().run()} active={state.underline} label="Podcrtano"><u>U</u></B>
        <B on={() => editor.chain().focus().toggleStrike().run()} active={state.strike} label="Precrtano"><s>S</s></B>
        <span className="rte-sep" />
        <B on={() => editor.chain().focus().toggleHeading({ level: 2 }).run()} active={state.h2} label="Naslov">H2</B>
        <B on={() => editor.chain().focus().toggleHeading({ level: 3 }).run()} active={state.h3} label="Podnaslov">H3</B>
        <span className="rte-sep" />
        <B on={() => editor.chain().focus().toggleBulletList().run()} active={state.bullet} label="Popis">• —</B>
        <B on={() => editor.chain().focus().toggleOrderedList().run()} active={state.ordered} label="Numerirani popis">1.</B>
        <B on={() => editor.chain().focus().toggleBlockquote().run()} active={state.quote} label="Citat"><Icon name="quote" size={18} /></B>
        <B on={setLink} active={state.link} label="Poveznica"><Icon name="link" size={18} /></B>
        <span className="rte-sep" />
        <B on={() => editor.chain().focus().undo().run()} label="Poništi"><Icon name="undo" size={18} /></B>
        <B on={() => editor.chain().focus().redo().run()} label="Ponovi"><Icon name="redo" size={18} /></B>
      </div>
      <EditorContent editor={editor} />
    </div>
  )
}
