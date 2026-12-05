/* Iraná Natural — Máscaras de formulário (CPF, CEP, Telefone)
 * Compartilhado entre frontend e admin.
 * Ativado por data-mask="cpf|cep|telefone" nos inputs.
 */
'use strict';

(function () {
    function aplicarMascaras() {
        document.querySelectorAll('[data-mask="cpf"]').forEach(function (input) {
            input.addEventListener('input', function () {
                var v = this.value.replace(/\D/g, '').substring(0, 11);
                if (v.length > 9)      v = v.replace(/(\d{3})(\d{3})(\d{3})(\d{0,2})/, '$1.$2.$3-$4');
                else if (v.length > 6) v = v.replace(/(\d{3})(\d{3})(\d{0,3})/, '$1.$2.$3');
                else if (v.length > 3) v = v.replace(/(\d{3})(\d{0,3})/, '$1.$2');
                this.value = v;
            });
        });

        document.querySelectorAll('[data-mask="cep"]').forEach(function (input) {
            input.addEventListener('input', function () {
                var v = this.value.replace(/\D/g, '').substring(0, 8);
                if (v.length > 5) v = v.replace(/(\d{5})(\d{0,3})/, '$1-$2');
                this.value = v;
            });
        });

        document.querySelectorAll('[data-mask="telefone"]').forEach(function (input) {
            input.addEventListener('input', function () {
                var v = this.value.replace(/\D/g, '').substring(0, 11);
                if (v.length > 10)     v = v.replace(/(\d{2})(\d{5})(\d{0,4})/, '($1) $2-$3');
                else if (v.length > 6) v = v.replace(/(\d{2})(\d{4})(\d{0,4})/, '($1) $2-$3');
                else if (v.length > 2) v = v.replace(/(\d{2})(\d{0,5})/, '($1) $2');
                this.value = v;
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', aplicarMascaras);
    } else {
        aplicarMascaras();
    }
})();

// ---- CEP autocomplete via ViaCEP ----
(function () {
    function iniciarCepAutocomplete() {
        document.querySelectorAll('[data-mask="cep"]').forEach(function (cepInput) {
            var form = cepInput.closest('form');
            if (!form) return;
            var elLog    = form.querySelector('[name="logradouro"]');
            var elBairro = form.querySelector('[name="bairro"]');
            var elCidade = form.querySelector('[name="cidade"]');
            var elUF     = form.querySelector('[name="estado"]');
            var elStatus = cepInput.parentElement.querySelector('[data-cep-status]');
            if (!elLog || !elBairro || !elCidade || !elUF) return;

            var lastCep    = '';
            var carregando = false;

            function lockEndereco(travar) {
                elLog.readOnly    = travar;
                elBairro.readOnly = travar;
                elCidade.readOnly = travar;
                if (travar) {
                    elUF.classList.add('select-readonly');
                    elUF.setAttribute('tabindex', '-1');
                } else {
                    elUF.classList.remove('select-readonly');
                    elUF.removeAttribute('tabindex');
                }
            }

            function setStatus(msg, tipo) {
                if (!elStatus) return;
                elStatus.textContent = msg || '';
                elStatus.className   = msg ? 'cep-status cep-status--' + tipo : 'cep-status';
            }

            function buscarCep(cep) {
                if (carregando || cep === lastCep) return;
                carregando = true;
                lastCep    = cep;
                setStatus('Buscando endereço…', 'info');

                fetch('https://viacep.com.br/ws/' + cep + '/json/')
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        carregando = false;
                        if (d.erro) {
                            setStatus('CEP não encontrado. Preencha o endereço manualmente.', 'erro');
                            lockEndereco(false);
                            elLog.focus();
                            return;
                        }
                        elLog.value    = d.logradouro  || '';
                        elBairro.value = d.bairro      || '';
                        elCidade.value = d.localidade  || '';
                        for (var i = 0; i < elUF.options.length; i++) {
                            if (elUF.options[i].value === (d.uf || '')) {
                                elUF.selectedIndex = i;
                                break;
                            }
                        }
                        lockEndereco(true);
                        if (!d.logradouro) {
                            elLog.readOnly = false;
                            setStatus('Informe a rua/avenida manualmente.', 'aviso');
                            elLog.focus();
                        } else {
                            setStatus('', '');
                        }
                    })
                    .catch(function () {
                        carregando = false;
                        setStatus('Erro ao buscar o CEP. Verifique sua conexão.', 'erro');
                        lockEndereco(false);
                    });
            }

            // Travar campos no carregamento da página
            lockEndereco(true);

            cepInput.addEventListener('input', function () {
                var cep = this.value.replace(/\D/g, '');
                if (cep.length === 0) {
                    lastCep = '';
                    lockEndereco(false);
                    setStatus('', '');
                } else if (cep.length === 8) {
                    buscarCep(cep);
                }
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciarCepAutocomplete);
    } else {
        iniciarCepAutocomplete();
    }
})();
