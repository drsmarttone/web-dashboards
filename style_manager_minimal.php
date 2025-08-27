<!DOCTYPE html>
<!-- style_editor_minimal.html -->
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <title>CodeMirror 5 – Custom CSS Colour Highlight</title>

  <!-- CodeMirror core CSS -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/codemirror@5.65.16/lib/codemirror.css"/>
  <style>
    .CodeMirror {
      height: auto;
      border: 1px solid #ccc;
      font-size: 14px;
    }

    /* Our custom token class: we’ll post-process these spans */
    .cm-color-literal {
      /* no static styling here */
    }
    /* Inline h2 and color input */
    h2 {
      display: inline-block;
      vertical-align: middle;
      margin: 0;
    }
    
    #global-color-input {
      display: inline-block;
      vertical-align: middle;
      margin: 0;
      width:5rem; height:2rem;
    }
    /* Grey out the jscolor picker when disabled */
    #global-color-input:disabled {
      opacity: 0.6;
      cursor: not-allowed;
      background-color: #ccc;
    }

    /* Optional: style the jscolor swatch itself when disabled */
    #global-color-input:disabled .jscolor-picker-icon {
      opacity: 0.4 !important;
    }

  </style>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jscolor/2.4.5/jscolor.min.js"></script>
</head>
<body>

<h2>Type CSS below—hex and rgb(a) literals get styled in their own colour</h2>

<textarea id="code" name="code">
/* Try editing me: */
.example {
  background-color: #e3f2fd;
  color: rgb(154,98,78);
  border: 2px dashed #aaf;
}

</textarea>

<!-- Always-visible global colour picker -->
<h2>Colour: </h2>
<input id="global-color-input"
      data-jscolor="{required:false,onInput:'applyGlobalColor(this)'}"
      value=""
      title="Global colour picker">

<script src="https://cdn.jsdelivr.net/npm/codemirror@5.65.16/lib/codemirror.js"></script>
<script src="https://cdn.jsdelivr.net/npm/codemirror@5.65.16/mode/css/css.js"></script>

<script>
(function() {
  // Configure jscolor
  if (window.jscolor && jscolor.presets && jscolor.presets.default) {
    jscolor.presets.default.format = 'any';
  }
  if (window.jscolor && typeof jscolor.install === 'function') {
    jscolor.install();
  } else {
    console.warn('jscolor library not loaded; color picker disabled');
  }

  // 1) Define a custom mode that wraps CSS and tags colour literals
  CodeMirror.defineMode("custom_css", function(config, parserConfig) {
    const cssMode = CodeMirror.getMode(config, "css");
    // Match #RGB, #RRGGBB, rgb(...), rgba(...)
    const colorRegex = /^(#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})\b|rgba?\([^)]+\))/;

    return {
      startState: function() {
        return { base: CodeMirror.startState(cssMode) };
      },
      token: function(stream, state) {
        // If the next chunk matches a CSS colour literal, consume & mark it
        if (stream.match(colorRegex)) {
          return "color-literal";  // maps to cm-color-literal
        }
        // otherwise delegate to the built-in CSS tokenizer
        return cssMode.token(stream, state.base);
      }
    };
  });

  // 2) Instantiate CodeMirror on our textarea
  const editor = CodeMirror.fromTextArea(document.getElementById("code"), {
    mode: "custom_css",
    lineNumbers: true,
    theme: "default",
    viewportMargin: Infinity
  });

  // Helper to style a single color span
  function styleColorSpan(span) {
    const txt = span.textContent.trim();
    // compute contrast (YIQ) for legibility
    let r, g, b;
    if (txt.startsWith("rgb")) {
      [r, g, b] = txt.match(/\d+/g).map(Number);
    } else {
      let hex = txt.slice(1);
      if (hex.length === 3) hex = hex.split("").map(c=>c+c).join("");
      r = parseInt(hex.substr(0,2),16);
      g = parseInt(hex.substr(2,2),16);
      b = parseInt(hex.substr(4,2),16);
    }
    const yiq = (r*299 + g*587 + b*114)/1000;
    const fg = yiq >= 128 ? "#000" : "#fff";
    // apply inline styles
    span.style.backgroundColor = txt;
    span.style.color           = fg;
    span.style.padding         = "0 2px";
    span.style.borderRadius    = "2px";
  }

  function applyInlineColours() {
    const wrapper = editor.getWrapperElement();
    wrapper.querySelectorAll(".cm-color-literal").forEach(styleColorSpan);
  }

  // Style spans on each line render
  editor.on("renderLine", (cm, line, element) => {
    element.querySelectorAll(".cm-color-literal").forEach(styleColorSpan);
  });
  // Re-style after doc swap
  editor.on("swapDoc", () => setTimeout(applyInlineColours, 20));
  // Re-style on changes
  editor.on("changes", () => setTimeout(applyInlineColours, 20));
  // Initial style pass
  setTimeout(applyInlineColours, 50);

  // Helper to convert rgb to hex
  function rgbToHex(r, g, b) {
    const to2 = v => v.toString(16).padStart(2, '0');
    return to2(r) + to2(g) + to2(b);
  }
  
  // jscolor-based global picker
  const globalPicker = document.getElementById('global-color-input');
  // Start disabled until a colour is selected
  globalPicker.disabled = true;
  let lastColorPos = null;
  // Keep track of original literal format: 'hex', 'rgb', or 'rgba'
  let lastColorFormat = null;

  // On cursor move, load current token colour into picker
  editor.on('cursorActivity', () => {
    const pos = editor.getCursor();
    const token = editor.getTokenAt(pos);
    if (token.type === 'color-literal') {
      const rawLiteral = token.string.trim();
      globalPicker.value = rawLiteral;
      lastColorPos = { line: pos.line, ch: pos.ch };
      // Detect original format to use same on write-back
      const txt = token.string.trim();
      if (txt.startsWith('rgba')) {
        lastColorFormat = 'rgba';
      } else if (txt.startsWith('rgb')) {
        lastColorFormat = 'rgb';
      } else {
        lastColorFormat = 'hex';
      }
      // Configure picker instance to match original format
      if (globalPicker.jscolor) {
        globalPicker.jscolor.format = lastColorFormat;
        globalPicker.jscolor.fromString(rawLiteral);
        // Override input display to preserve original format
        globalPicker.value = rawLiteral;
        globalPicker.jscolor.redraw();
      }
      // Enable picker when over a colour
      globalPicker.disabled = false;
    } else {
      lastColorPos = null;
      // Clear picker when not over a colour
      if (globalPicker.jscolor && typeof globalPicker.jscolor.fromString === 'function') {
        globalPicker.jscolor.fromString('');
      }
      // Disable picker when not over a colour
      globalPicker.disabled = true;
      lastColorFormat = null;
    }
  });

  // Callback from jscolor when user picks or clears a color
  function applyGlobalColor(picker) {
    if (!lastColorPos) return;
    const doc = editor.getDoc();
    const { line, ch } = lastColorPos;
    const text = doc.getLine(line);
    const regex = /#(?:[0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})\b|rgba?\([^)]*\)/g;
    let match, start, end;
    while ((match = regex.exec(text))) {
      if (ch >= match.index && ch <= match.index + match[0].length) {
        start = match.index;
        end = match.index + match[0].length;
        break;
      }
    }
    if (start == null) return;
    // Use picker.toString() which returns hex or rgba, empty if cleared
    let newVal = 'none';
    if (lastColorFormat === 'rgba') {
      newVal = picker.toRGBAString();
    } else if (lastColorFormat === 'rgb') {
      newVal = picker.toRGBString();
    } else if (lastColorFormat === 'hex') {
      newVal = picker.toHEXString();
    }
    // Fallback if empty
    if (!newVal) newVal = 'none';
    doc.replaceRange(newVal, {line, ch: start}, {line, ch: end});
    applyInlineColours();
  }
  
  // Expose applyGlobalColor to global scope
  window.applyGlobalColor = applyGlobalColor;

})();
</script>

</body>
</html>