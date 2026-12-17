((Drupal, once) => { Drupal.behaviors.v91Demo = { attach(context) {
      once('v91-reservation-demo', '#reservas .v91-panel form', context).forEach((form) => {
        const name = form.querySelector('[name="nombre"]');
        if (!name) return;
        const group = document.createElement('div');
        group.className = 'v91-demo-dni';
        const label = document.createElement('label');
        label.textContent = 'DNI de prueba';
        const input = document.createElement('input');
        input.type = 'text';
        input.inputMode = 'numeric';
        input.maxLength = 8;
        input.placeholder = 'Ej. 12345678';
        label.append(input);
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'v91-outline';
        button.textContent = 'Completar nombre';
        const status = document.createElement('p');
        status.setAttribute('role', 'status');
        const examples = { '12345678': 'María Torres Salazar', '87654321': 'Luis Rojas Flores' };
        button.addEventListener('click', () => {
          const value = input.value.trim();
          if (Object.hasOwn(examples, value)) {
            name.value = examples[value];
            name.dispatchEvent(new Event('input', { bubbles: true }));
            status.textContent = 'Nombre de ejemplo completado.';
          } else {
            status.textContent = 'Usa 12345678 o 87654321 para la demostración, o escribe tu nombre.';
          }
        });
        group.append(label, button, status);
        name.closest('.form-item')?.before(group);
      });

} }; })(Drupal, once);
